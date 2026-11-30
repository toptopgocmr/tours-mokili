<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * « Mes reservations » : toutes les reservations du client, tous services
 * confondus. Une reservation faite sans payer (« payer plus tard ») reste ici
 * avec un bouton « Payer maintenant » qui ouvre le paiement habituel.
 */
class ReservationController extends Controller
{
    protected const SERVICES = [
        'FlightBooking' => ['Vol', '✈️'],
        'TravelOffer' => ['Voyage', '🚌'],
        'LodgingListing' => ['Logement', '🏨'],
        'Vehicle' => ['Voiture', '🚗'],
        'Event' => ['Tourisme', '🎟️'],
        'AttractionPark' => ['Tourisme', '🎡'],
        'FreightOffer' => ['Fret', '📦'],
    ];

    protected const STATUSES = [
        'awaiting_payment' => ['A payer', 'amber'],
        'pending' => ['Paiement en cours', 'sky'],
        'confirmed' => ['Payee', 'emerald'],
        'completed' => ['Terminee', 'slate'],
        'cancelled' => ['Annulee', 'rose'],
        'refunded' => ['Remboursee', 'slate'],
        'failed' => ['Paiement echoue', 'rose'],
        'expired' => ['Expiree (non payee a temps)', 'slate'],
    ];

    public function index(Request $request): Response
    {
        $bookings = Booking::query()
            ->where('user_id', $request->user()->id)
            ->with('bookable')
            ->latest()
            ->paginate(15)
            ->through(fn (Booking $b) => $this->row($b));

        return Inertia::render('Reservations/Index', [
            'bookings' => $bookings,
            'toPay' => Booking::query()->where('user_id', $request->user()->id)->where('status', 'awaiting_payment')->count(),
        ]);
    }

    protected function row(Booking $b): array
    {
        \App\Services\Bookings\PayLater::expireIfDue($b);

        $item = $b->bookable;
        $kind = class_basename((string) $b->bookable_type);
        [$service, $icon] = self::SERVICES[$kind] ?? ['Reservation', '🧾'];
        [$statusLabel, $color] = self::STATUSES[$b->status] ?? [ucfirst(str_replace('_', ' ', (string) $b->status)), 'slate'];

        $title = $item?->title ?? $item?->name ?? ($b->meta['destination'] ?? null) ?? $service;
        $subtitle = null;
        $date = $b->starts_at;
        $detailUrl = null;
        $expired = false;

        if ($kind === 'FlightBooking' && $item) {
            $subtitle = trim(($item->origin ?? '').' → '.($item->destination ?? ''), ' →');
            $date = $item->depart_date ?? $date;
            $detailUrl = route('voyage.vols.dossier', $item);
        } elseif ($kind === 'TravelOffer' && $item) {
            $subtitle = trim(($item->origin_city ?? '').' → '.($item->destination_city ?? ''), ' →');
            $date = $item->departure_at ?? $date;
            $detailUrl = $item->slug ? route('voyage.show', $item->slug) : null;
            // Trajet deja parti : on ne peut plus payer
            $expired = $item->type === 'circuit' && $item->departure_at && $item->departure_at->isPast();
        } elseif ($kind === 'LodgingListing' && $item?->slug) {
            $subtitle = $item->city ?? null;
            $detailUrl = route('logement.show', $item->slug);
        } elseif ($kind === 'Vehicle' && $item?->slug) {
            $detailUrl = route('voiture.show', $item->slug);
        }

        $toPay = $b->status === 'awaiting_payment' && ! $expired;

        return [
            'id' => $b->id,
            'reference' => $b->reference,
            'service' => $service,
            'icon' => $icon,
            'title' => $title,
            'subtitle' => $subtitle,
            'date' => $date ? \Illuminate\Support\Carbon::parse($date)->toIso8601String() : null,
            'quantity' => (int) $b->quantity,
            'total' => (float) $b->total_amount,
            'currency' => $b->currency,
            'status' => $b->status,
            'status_label' => $expired && $b->status === 'awaiting_payment' ? 'Expiree (depart passe)' : $statusLabel,
            'status_color' => $expired && $b->status === 'awaiting_payment' ? 'slate' : $color,
            'pay_url' => $toPay ? route('checkout.show', $b) : null,
            'pay_before' => $toPay ? \App\Services\Bookings\PayLater::payBefore($b)?->toIso8601String() : null,
            'receipt_url' => in_array($b->status, ['confirmed', 'completed'], true) ? route('checkout.receipt', $b) : null,
            'detail_url' => $detailUrl,
            'created_at' => $b->created_at?->toIso8601String(),
        ];
    }
}
