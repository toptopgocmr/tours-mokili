<?php

namespace App\Services\Fret;

use App\Models\Booking;
use App\Models\Fret\Claim;
use App\Models\Fret\FreightOffer;
use App\Models\Fret\Quote;
use App\Models\Fret\QuoteRequest;
use App\Models\Fret\Shipment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * FRET - devis en fonction de la demande :
 * 1. le client decrit son envoi (demande) ;
 * 2. un devis detaille est calcule aussitot (QuoteCalculator), estimation ;
 * 3. l'equipe MOKILI TOUR peut le reviser (nouvelle version, prix ferme) ;
 * 4. le client accepte : commande = reservation a payer + code de suivi.
 * Meme logique pour le site et l'app (API /api/fret/quote-requests...).
 */
class FreightQuotes
{
    public function __construct(private QuoteCalculator $calculator) {}

    public static function rules(): array
    {
        return [
            'offer_slug' => ['nullable', 'string', 'max:255'],
            'mode' => ['required', 'in:air,mer,route'],
            'origin_city' => ['required', 'string', 'max:120'],
            'origin_country' => ['required', 'string', 'size:2'],
            'destination_city' => ['required', 'string', 'max:120'],
            'destination_country' => ['required', 'string', 'size:2'],
            'cargo_type' => ['required', 'in:'.implode(',', array_keys(QuoteRequest::CARGO_TYPES))],
            'description' => ['required', 'string', 'min:10', 'max:2000'],
            'weight_kg' => ['nullable', 'numeric', 'min:0.1', 'max:1000000', 'required_unless:load_type,FCL'],
            'volume_m3' => ['nullable', 'numeric', 'min:0.001', 'max:10000'],
            'dimensions' => ['nullable', 'string', 'max:120'],
            'packages' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'load_type' => ['nullable', 'in:LCL,FCL'],
            'container_type' => ['nullable', 'string', 'max:10', 'required_if:load_type,FCL'],
            'declared_value' => ['nullable', 'numeric', 'min:0', 'max:100000000000'],
            'desired_pickup_date' => ['nullable', 'date', 'after_or_equal:today'],
            'services' => ['nullable', 'array'],
            'services.*' => ['in:'.implode(',', array_keys(QuoteRequest::SERVICES))],
            'dangerous_goods' => ['boolean'],
            'contact_name' => ['nullable', 'string', 'max:120'],
            'contact_phone' => ['nullable', 'string', 'max:40'],
        ];
    }

    public static function messages(): array
    {
        return [
            'weight_kg.required_unless' => 'Indiquez le poids en kg.',
            'container_type.required_if' => 'Indiquez le type de conteneur (ex : 20GP, 40HC).',
            'description.min' => 'Decrivez la marchandise (10 caracteres minimum).',
        ];
    }

    /** Cree la demande et son devis automatique. */
    public function createRequest(User $user, array $data): QuoteRequest
    {
        $offer = ! empty($data['offer_slug'])
            ? FreightOffer::query()->active()->where('slug', $data['offer_slug'])->first()
            : null;
        unset($data['offer_slug']);
        $data['origin_country'] = strtoupper($data['origin_country']);
        $data['destination_country'] = strtoupper($data['destination_country']);
        if (($data['mode'] ?? null) !== 'mer') {
            $data['load_type'] = null;
        }

        return DB::transaction(function () use ($user, $data, $offer) {
            $request = QuoteRequest::create($data + [
                'user_id' => $user->id,
                'freight_offer_id' => $offer?->id,
                'contact_name' => $data['contact_name'] ?? $user->name,
                'contact_phone' => $data['contact_phone'] ?? $user->phone ?? null,
                'status' => 'DEMANDE_ENVOYEE',
            ]);
            $this->automaticQuote($request);

            return $request->fresh();
        });
    }

    /** Devis calcule d'apres la demande (estimation, a confirmer). */
    public function automaticQuote(QuoteRequest $request): Quote
    {
        $calc = $this->calculator->calculate($request->loadMissing('offer'));

        return $this->storeQuote($request, [
            'lines' => $calc['lines'],
            'total_amount' => $calc['total'],
            'chargeable_weight' => $calc['chargeable_weight'],
            'transit_days' => $calc['transit_days'],
            'exclusions' => $calc['exclusions'],
            'is_firm' => false,
            'is_automatic' => true,
            'conditions' => 'Devis etabli automatiquement d\'apres votre demande. Le prix est confirme apres verification '
                .'du poids et des dimensions au depot ; en cas d\'ecart, un devis revise vous est propose avant tout paiement.',
        ]);
    }

    /** Revision par l'equipe MOKILI TOUR (nouvelle version, remplace la precedente). */
    public function revise(User $staff, QuoteRequest $request, array $data): Quote
    {
        if (in_array($request->status, ['DEVIS_ACCEPTE', 'ANNULE'], true)) {
            throw ValidationException::withMessages(['lines' => 'Cette demande est deja cloturee.']);
        }
        $lines = collect($data['lines'])->map(fn ($l) => [
            'label' => trim($l['label']),
            'kind' => $l['kind'],
            'amount' => round((float) ($l['amount'] ?? 0), 2),
        ])->filter(fn ($l) => $l['label'] !== '')->values()->all();
        $total = collect($lines)->whereIn('kind', ['included', 'estimated'])->sum('amount');
        if ($total <= 0) {
            throw ValidationException::withMessages(['lines' => 'Le total du devis doit etre superieur a zero.']);
        }

        return $this->storeQuote($request, [
            'lines' => $lines,
            'total_amount' => $total,
            'transit_days' => $data['transit_days'] ?? null,
            'exclusions' => $data['exclusions'] ?? null,
            'conditions' => $data['conditions'] ?? null,
            'is_firm' => (bool) ($data['is_firm'] ?? true),
            'is_automatic' => false,
            'created_by' => $staff->id,
            'valid_until' => $data['valid_until'] ?? null,
        ]);
    }

    private function storeQuote(QuoteRequest $request, array $attrs): Quote
    {
        $attrs['valid_until'] = ($attrs['valid_until'] ?? null)
            ?: now()->addDays((int) config('catalogue.fret.tarifs.validity_days', 15))->toDateString();

        return DB::transaction(function () use ($request, $attrs) {
            Quote::where('quote_request_id', $request->id)->where('status', 'sent')->update(['status' => 'superseded']);
            $quote = Quote::create($attrs + [
                'quote_request_id' => $request->id,
                'version' => (int) Quote::where('quote_request_id', $request->id)->max('version') + 1,
                'currency' => 'XAF',
                'status' => 'sent',
            ]);
            $request->update(['status' => 'DEVIS_TRANSMIS']);

            return $quote;
        });
    }

    /** Acceptation explicite : cree la commande (reservation a payer + expedition suivie). */
    public function accept(User $user, Quote $quote): Quote
    {
        $request = $quote->request;
        abort_unless($request->user_id === $user->id, 403);
        if ($quote->status !== 'sent') {
            throw ValidationException::withMessages(['quote' => 'Ce devis n\'est plus valable (remplace, refuse ou deja accepte).']);
        }
        if ($quote->isExpired()) {
            $quote->update(['status' => 'expired']);
            throw ValidationException::withMessages(['quote' => 'Ce devis a expire. Demandez un nouveau devis.']);
        }

        return DB::transaction(function () use ($user, $quote, $request) {
            $shipment = Shipment::create([
                'user_id' => $user->id,
                'origin_city' => $request->origin_city,
                'origin_country' => $request->origin_country,
                'destination_city' => $request->destination_city,
                'destination_country' => $request->destination_country,
                'weight_kg' => $request->weight_kg ?? 0,
                'dimensions' => $request->dimensions,
                'mode' => $request->mode,
                'package_type' => $this->packageType($request->cargo_type),
                'package_description' => Str::limit($request->description, 250),
                'status' => 'enregistre',
                'estimated_price' => $quote->total_amount,
                'currency' => $quote->currency,
            ]);
            $booking = Booking::create([
                'user_id' => $user->id,
                'bookable_type' => Quote::class,
                'bookable_id' => $quote->id,
                'quantity' => 1,
                'unit_price' => $quote->total_amount,
                'total_amount' => $quote->total_amount,
                'currency' => $quote->currency,
                'status' => 'awaiting_payment',
                'meta' => [
                    'origin' => $request->origin_city,
                    'destination' => $request->destination_city,
                    'tracking_code' => $shipment->tracking_code,
                    'shipment_id' => $shipment->id,
                    'quote' => $quote->reference,
                ],
            ]);
            $quote->update([
                'status' => 'accepted',
                'accepted_at' => now(),
                'order_reference' => 'CMD-'.strtoupper(Str::random(8)),
                'booking_id' => $booking->id,
                'shipment_id' => $shipment->id,
                'pickup_instructions' => in_array('pickup', $request->services ?? [], true)
                    ? "Enlevement a {$request->origin_city} : l'equipe MOKILI TOUR vous appelle pour fixer le rendez-vous apres paiement."
                    : "Deposez votre envoi au point MOKILI TOUR de {$request->origin_city} avec le code de suivi {$shipment->tracking_code}.",
            ]);
            $request->update(['status' => 'DEVIS_ACCEPTE']);

            return $quote->fresh();
        });
    }

    public function refuse(User $user, Quote $quote): Quote
    {
        abort_unless($quote->request->user_id === $user->id, 403);
        if ($quote->status !== 'sent') {
            throw ValidationException::withMessages(['quote' => 'Ce devis ne peut plus etre refuse.']);
        }
        $quote->update(['status' => 'refused']);

        return $quote;
    }

    /** Annulation d'une commande non payee. */
    public function cancelOrder(User $user, Quote $quote): Quote
    {
        abort_unless($quote->request->user_id === $user->id, 403);
        if ($this->isPaid($quote)) {
            throw ValidationException::withMessages(['order' => 'Commande deja payee : ouvrez une reclamation pour toute demande.']);
        }
        DB::transaction(function () use ($quote) {
            $quote->update(['cancelled_at' => now()]);
            $quote->booking?->update(['status' => 'cancelled']);
            $quote->shipment?->update(['status' => 'annule']);
            $quote->request->update(['status' => 'ANNULE']);
        });

        return $quote->fresh();
    }

    public function openClaim(User $user, Quote $quote, array $data): Claim
    {
        abort_unless($quote->request->user_id === $user->id, 403);
        if (! $this->isPaid($quote)) {
            throw ValidationException::withMessages(['order_reference' => 'La reclamation est possible apres paiement de la commande.']);
        }

        return $quote->claims()->create(['user_id' => $user->id, 'reason' => $data['reason'], 'description' => $data['description']]);
    }

    public function isPaid(Quote $quote): bool
    {
        $b = $quote->booking;

        return $b && (in_array($b->status, ['confirmed', 'paid', 'completed'], true) || $b->payments()->where('status', 'paid')->exists());
    }

    /** JSON d'une demande (app mobile, site). */
    public function requestJson(QuoteRequest $r): array
    {
        $quotes = Quote::where('quote_request_id', $r->id)->orderByDesc('version')->get();

        return array_merge($r->withoutRelations()->toArray(), [
            'quotes_count' => $quotes->count(),
            'quotes' => $quotes->map(fn (Quote $q) => $this->quoteJson($q))->values()->all(),
        ]);
    }

    public function quoteJson(Quote $q): array
    {
        if ($q->status === 'sent' && $q->isExpired()) {
            $q->update(['status' => 'expired']);
        }

        return $q->only(['id', 'reference', 'version', 'status', 'lines', 'total_amount', 'currency', 'chargeable_weight',
            'is_firm', 'is_automatic', 'transit_days', 'conditions', 'exclusions', 'order_reference', 'created_at']) + [
                'valid_until' => $q->valid_until?->toDateString(),
                'status_label' => ['sent' => 'En attente de votre reponse', 'accepted' => 'Accepte', 'refused' => 'Refuse', 'expired' => 'Expire', 'superseded' => 'Remplace'][$q->status] ?? $q->status,
                'partner' => ['name' => 'MOKILI TOUR'],
            ];
    }

    /** Commande = devis accepte (statut paiement / livraison distincts). */
    public function orderJson(Quote $q): array
    {
        $q->loadMissing(['request', 'booking', 'shipment', 'claims']);
        $r = $q->request;
        $s = $q->shipment;
        $paidAt = $q->booking?->payments()->where('status', 'paid')->latest('paid_at')->value('paid_at')
            ?? ($this->isPaid($q) ? $q->booking?->updated_at : null);

        [$status, $label] = match (true) {
            $q->cancelled_at !== null => ['ANNULE', 'Commande annulee'],
            $s?->status === 'livre' => ['LIVRE', 'Livree'],
            $paidAt !== null && in_array($s?->status, ['en_transit', 'dedouanement'], true) => ['EN_TRANSIT', 'Payee - en cours d\'acheminement'],
            $paidAt !== null => ['PAYE', 'Payee - expedition en preparation'],
            default => ['DEVIS_ACCEPTE', 'Devis accepte - en attente de paiement'],
        };

        $events = collect([
            $s?->created_at ? ['status' => 'enregistre', 'location' => $r->origin_city, 'occurred_at' => $s->created_at->toIso8601String(), 'comment' => 'Commande enregistree'] : null,
            $s?->picked_up_at ? ['status' => 'pris_en_charge', 'location' => $r->origin_city, 'occurred_at' => $s->picked_up_at->toIso8601String(), 'comment' => null] : null,
            $s?->delivered_at ? ['status' => 'livre', 'location' => $r->destination_city, 'occurred_at' => $s->delivered_at->toIso8601String(), 'comment' => null] : null,
        ])->filter()->values()->all();

        return [
            'reference' => $q->order_reference,
            'quote_reference' => $q->reference,
            'request_reference' => $r->reference,
            'status' => $status,
            'status_label' => $label,
            'total_amount' => $q->total_amount,
            'currency' => $q->currency,
            'booking_id' => $status === 'ANNULE' ? null : $q->booking_id,
            'payment_confirmed_at' => $paidAt ? \Illuminate\Support\Carbon::parse($paidAt)->toIso8601String() : null,
            'pickup_instructions' => $q->pickup_instructions,
            'accepted_at' => $q->accepted_at?->toIso8601String(),
            'frozen_terms' => [
                'title' => $q->title,
                'origin' => "{$r->origin_city} ({$r->origin_country})",
                'destination' => "{$r->destination_city} ({$r->destination_country})",
                'lines' => $q->lines,
                'is_firm' => $q->is_firm,
                'exclusions' => $q->exclusions,
                'conditions' => $q->conditions,
                'version' => $q->version,
            ],
            'shipment' => $s ? ['tracking_code' => $s->tracking_code, 'status' => $s->status, 'events' => $events] : null,
            'claims' => $q->claims->map(fn (Claim $c) => $c->only(['reference', 'reason', 'status', 'created_at']))->values()->all(),
        ];
    }

    private function packageType(string $cargo): string
    {
        return match ($cargo) {
            'documents' => 'documents',
            'vehicule' => 'vehicule',
            'conteneur' => 'conteneur',
            default => 'marchandise',
        };
    }
}
