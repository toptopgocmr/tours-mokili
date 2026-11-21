<?php

namespace App\Http\Controllers\Divertissement;

use App\Http\Controllers\Controller;
use App\Models\Divertissement\Event;
use App\Models\Guide\Business;
use App\Models\Loisirs\AttractionPark;
use App\Services\Catalogue\TourismeCatalog;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * TOURISME (ex-Divertissement). Onglets : Concerts & spectacles, Cinema,
 * Parcs, Night club, Restaurant, Bar lounge, Visite - voir
 * config/catalogue.php. "Tout" presente un apercu de chaque onglet.
 */
class EventController extends Controller
{
    public function index(Request $request, TourismeCatalog $catalog): Response
    {
        $tab = $catalog->resolveTab($request->string('tab')->toString(), $request->string('category')->toString());
        $filters = [
            'city' => $request->string('city')->toString() ?: null,
            'type' => $request->string('type')->toString() ?: null,
            'q' => $request->string('q')->toString() ?: null,
        ];

        // Toutes les cartes (TOUT = tous les onglets), puis pagination 12 par page.
        $all = $catalog->cards($tab, $filters);
        $page = max(1, $request->integer('page', 1));
        $perPage = 12;
        $counts = $tab ? null : $all->countBy('tab');

        return Inertia::render('Divertissement/Index', [
            'tabs' => collect($catalog->tabs())->map(fn ($t) => $t['label']),
            'tab' => $tab,
            'filters' => (object) array_filter($filters + ['tab' => $tab]),
            'parkCategories' => AttractionPark::CATEGORIES,
            'cities' => $catalog->cities(),
            'counts' => $counts,
            'cards' => [
                'data' => $all->forPage($page, $perPage)->values(),
                'total' => $all->count(),
                'page' => $page,
                'last_page' => max(1, (int) ceil($all->count() / $perPage)),
            ],
        ]);
    }

    public function show(Event $event): Response
    {
        abort_unless($event->is_active && $event->status === 'published', 404);

        return Inertia::render('Divertissement/Show', [
            'event' => $event,
            'seatsLeft' => $event->seatsLeft(),
            'onSale' => $event->isOnSale(),
            'venue' => $event->business?->only(['slug', 'name', 'city', 'address']),
            // Autres seances du meme titre dans la meme salle (changer d'horaire).
            'otherShowtimes' => $event->business
                ? \App\Services\Tourisme\VenueProgramme::events($event->business)
                    ->filter(fn (Event $e) => mb_strtolower($e->title) === mb_strtolower($event->title) && $e->id !== $event->id)
                    ->map(fn (Event $e) => ['slug' => $e->slug, 'starts_at' => $e->starts_at?->format('Y-m-d\TH:i:s'), 'language' => $e->language])
                    ->values()
                : [],
        ]);
    }

    /** Achat de billets (site) : reservation puis paiement au checkout commun. */
    public function book(\App\Http\Requests\StoreBookingRequest $request, Event $event): \Illuminate\Http\RedirectResponse
    {
        abort_unless($event->is_active && $event->status === 'published', 404);
        $quantity = (int) $request->integer('quantity', 1);
        $event->assertCanSell($quantity);
        $price = (float) $event->final_price;

        $booking = \App\Models\Booking::create([
            'user_id' => $request->user()->id,
            'bookable_type' => Event::class,
            'bookable_id' => $event->id,
            'quantity' => $quantity,
            'unit_price' => $price,
            'total_amount' => $price * $quantity,
            'currency' => $event->currency,
            'starts_at' => $event->starts_at,
            'ends_at' => $event->ends_at,
            'status' => 'awaiting_payment',
        ]);

        return redirect()->route('checkout.show', $booking)
            ->with('success', 'Billets reserves. Choisissez votre moyen de paiement pour confirmer.');
    }
}
