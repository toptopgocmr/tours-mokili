<?php

namespace App\Http\Controllers\Fret;

use App\Http\Controllers\Controller;
use App\Models\Fret\FreightOffer;
use App\Models\Fret\Quote;
use App\Models\Fret\QuoteRequest;
use App\Services\Fret\FreightQuotes;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Site - FRET : demander un devis, consulter / imprimer / accepter le devis. */
class QuoteController extends Controller
{
    public function __construct(private FreightQuotes $quotes) {}

    public function index(Request $request): Response
    {
        return Inertia::render('Fret/Devis/Index', [
            'requests' => QuoteRequest::query()->where('user_id', $request->user()->id)
                ->with('currentQuote')->latest()->paginate(15),
        ]);
    }

    public function create(Request $request): Response
    {
        $offer = $request->filled('offre') ? FreightOffer::query()->active()->where('slug', $request->string('offre'))->first() : null;

        return Inertia::render('Fret/Devis/Create', [
            'offer' => $offer?->only(['slug', 'title', 'mode', 'origin_city', 'origin_country', 'destination_city', 'destination_country', 'price_per_kg', 'currency']),
            'cargoTypes' => QuoteRequest::CARGO_TYPES,
            'services' => QuoteRequest::SERVICES,
            'countries' => \App\Support\DirectoryCountries::all(),
            // Pre-remplissage depuis l'estimateur de la page Fret (?type=&poids=).
            'prefill' => array_filter([
                'cargo_type' => match ($request->string('type')->toString()) {
                    'document' => 'documents', 'colis', 'express' => 'colis', default => null,
                },
                'weight_kg' => $request->float('poids') ?: null,
                'mode' => $request->string('type')->toString() === 'express' ? 'air' : null,
            ]),
            'contact' => ['name' => $request->user()->name, 'phone' => $request->user()->phone ?? null],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate(FreightQuotes::rules(), FreightQuotes::messages());
        $r = $this->quotes->createRequest($request->user(), $data);

        return redirect()->route('fret.devis.show', $r->reference)
            ->with('success', 'Votre devis est pret. Verifiez le detail puis acceptez-le pour reserver.');
    }

    public function show(Request $request, QuoteRequest $quoteRequest): Response
    {
        abort_unless($quoteRequest->user_id === $request->user()->id || in_array($request->user()->role, ['admin', 'agent'], true), 404);

        return Inertia::render('Fret/Devis/Show', [
            'request' => $this->quotes->requestJson($quoteRequest),
            'services' => QuoteRequest::SERVICES,
            'kinds' => Quote::LINE_KINDS,
            'client' => $quoteRequest->user->only(['name', 'email', 'phone']),
            'order' => ($accepted = $quoteRequest->quotes()->whereNotNull('order_reference')->first())
                ? $this->quotes->orderJson($accepted) : null,
        ]);
    }

    public function accept(Request $request, Quote $quote): RedirectResponse
    {
        $request->validate(['accept_terms' => ['accepted']], ['accept_terms.accepted' => 'Cochez la case pour accepter le devis et ses conditions.']);
        $quote = $this->quotes->accept($request->user(), $quote);

        return redirect()->route('checkout.show', $quote->booking_id)
            ->with('success', "Devis accepte. Code de suivi : {$quote->shipment->tracking_code}. Reglez maintenant par Mobile Money.");
    }

    public function refuse(Request $request, Quote $quote): RedirectResponse
    {
        $this->quotes->refuse($request->user(), $quote);

        return back()->with('success', 'Devis refuse. Vous pouvez modifier votre demande ou nous contacter.');
    }

    public function cancel(Request $request, Quote $quote): RedirectResponse
    {
        $this->quotes->cancelOrder($request->user(), $quote);

        return back()->with('success', 'Commande annulee.');
    }
}
