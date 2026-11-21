<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Divertissement\Event;
use App\Models\Guide\Business;
use App\Services\Tourisme\VenueProgramme;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Admin > Societes partenaires > Programme : films, series, spectacles et
 * concerts d'un cinema ou d'une salle, avec leurs seances. Chaque seance
 * devient un evenement publie de la billetterie (achat de billets sur le site
 * et l'app, paiement Mobile Money au checkout commun).
 */
class ProgrammeController extends Controller
{
    public function index(Business $business): Response
    {
        abort_unless(VenueProgramme::hasProgramme($business), 404);

        $seances = Event::query()
            ->atVenue($business)
            ->where('starts_at', '>=', Event::localNow()->subHours(3))
            ->orderBy('starts_at')
            ->limit(500)
            ->get();

        return Inertia::render('Admin/Partners/Programme', [
            'business' => $business->only(['id', 'slug', 'name', 'city', 'category', 'category_label']),
            'formats' => Event::FORMATS,
            'seances' => $seances->map(fn (Event $e) => [
                'id' => $e->id,
                'title' => $e->title,
                'format' => $e->format ?? VenueProgramme::guessFormat($e),
                'genre' => $e->genre,
                'language' => $e->language,
                'starts_at' => $e->starts_at?->format('Y-m-d\TH:i'),
                'price' => (float) $e->price,
                'currency' => $e->currency,
                'capacity' => $e->capacity,
                'sold' => $e->seatsTaken(),
                'image_url' => $e->image_url,
                'visible' => $e->is_active && $e->status === 'published',
            ])->values(),
        ]);
    }

    public function store(Request $request, Business $business): RedirectResponse
    {
        abort_unless(VenueProgramme::hasProgramme($business), 404);

        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'format' => ['required', 'in:'.implode(',', array_keys(Event::FORMATS))],
            'genre' => ['nullable', 'string', 'max:80'],
            'duration_minutes' => ['nullable', 'integer', 'min:1', 'max:600'],
            'language' => ['nullable', 'string', 'max:20'],
            'age_rating' => ['nullable', 'string', 'max:10'],
            'description' => ['nullable', 'string', 'max:5000'],
            'price' => ['required', 'numeric', 'min:0'],
            'currency' => ['required', 'string', 'size:3'],
            'capacity' => ['required', 'integer', 'min:0', 'max:100000'],
            'image' => ['nullable', 'image', 'max:4096'],
            'image_url' => ['nullable', 'url', 'max:500'],
            'showtimes' => ['required', 'array', 'min:1', 'max:60'],
            'showtimes.*' => ['required', 'date'],
        ], [
            'showtimes.required' => 'Ajoutez au moins une seance (date et heure).',
        ]);

        $image = $request->hasFile('image')
            ? $request->file('image')->store('divertissement', 'public')
            : ($data['image_url'] ?? null);

        $times = collect($data['showtimes'])
            ->map(fn ($t) => Carbon::parse($t)->seconds(0))
            ->unique(fn (Carbon $t) => $t->format('Y-m-d H:i'))
            ->sort()
            ->values();

        DB::transaction(function () use ($times, $data, $business, $image) {
            foreach ($times as $start) {
                Event::create([
                    'business_id' => $business->id,
                    'title' => $data['title'],
                    'category' => Event::FORMAT_CATEGORIES[$data['format']],
                    'format' => $data['format'],
                    'genre' => $data['genre'] ?? null,
                    'duration_minutes' => $data['duration_minutes'] ?? null,
                    'language' => $data['language'] ?? null,
                    'age_rating' => $data['age_rating'] ?? null,
                    'description' => $data['description'] ?? null,
                    'venue' => $business->name,
                    'city' => $business->city,
                    'country' => $business->country ?: 'CG',
                    'starts_at' => $start,
                    'ends_at' => ! empty($data['duration_minutes']) ? $start->copy()->addMinutes((int) $data['duration_minutes']) : null,
                    'price' => $data['price'],
                    'currency' => strtoupper($data['currency']),
                    'capacity' => $data['capacity'],
                    'image' => $image,
                    'is_active' => true,
                    'status' => 'published',
                ]);
            }
        });

        return back()->with('success', $times->count() > 1
            ? "{$data['title']} : {$times->count()} seances ajoutees au programme."
            : "{$data['title']} : seance ajoutee au programme.");
    }

    /** Supprime des seances (une, ou toutes celles d'un titre). Les seances deja vendues sont masquees, pas supprimees. */
    public function destroy(Request $request, Business $business): RedirectResponse
    {
        $ids = $request->validate(['ids' => ['required', 'array', 'min:1'], 'ids.*' => ['integer']])['ids'];

        $removed = 0;
        $hidden = 0;
        Event::query()->atVenue($business)->whereIn('id', $ids)->get()->each(function (Event $e) use (&$removed, &$hidden) {
            if ($e->bookings()->exists()) {
                $e->update(['is_active' => false]);
                $hidden++;
            } else {
                $e->delete();
                $removed++;
            }
        });

        $msg = $removed ? "{$removed} seance(s) supprimee(s)." : '';
        if ($hidden) {
            $msg .= " {$hidden} seance(s) avec des billets vendus : retiree(s) de la vente (les reservations restent dans Admin > Reservations).";
        }

        return back()->with('success', trim($msg) ?: 'Aucune seance supprimee.');
    }
}
