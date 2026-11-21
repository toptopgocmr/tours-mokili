<?php

namespace App\Services\Tourisme;

use App\Models\Divertissement\Event;
use App\Models\Guide\Business;
use Illuminate\Support\Collection;

/**
 * Programme d'un cinema ou d'une salle de spectacle (fiche partenaire, site et
 * app) : les seances a venir regroupees par titre (film, serie, spectacle,
 * concert), chacune avec ses horaires et ses places restantes. Chaque seance
 * est un evenement de la billetterie : on achete ses billets puis on paie par
 * le checkout commun (Mobile Money).
 */
class VenueProgramme
{
    /** Categories de societes qui ont un programme et une billetterie. */
    public const VENUE_CATEGORIES = ['cinema', 'salle_spectacle'];

    /** Horizon du programme affiche. */
    public const DAYS = 30;

    public static function hasProgramme(Business $business): bool
    {
        return in_array($business->category, self::VENUE_CATEGORIES, true);
    }

    /** Seances a venir (objets Event), triees par date. */
    public static function events(Business $business): Collection
    {
        $now = Event::localNow();

        return Event::query()
            ->active()
            ->atVenue($business)
            ->where('starts_at', '>=', $now->copy()->subMinutes(15))
            ->where('starts_at', '<=', $now->copy()->addDays(self::DAYS))
            ->orderBy('starts_at')
            ->limit(300)
            ->get();
    }

    /**
     * Programme pret a afficher :
     * [{title, format, format_label, genre, duration_minutes, language, age_rating,
     *   description, image_url, price, final_price, currency, promo,
     *   showtimes: [{slug, starts_at, ends_at, seats_left, sold_out, price, final_price}]}]
     */
    public static function for(Business $business): array
    {
        if (! self::hasProgramme($business)) {
            return [];
        }

        return self::events($business)
            ->groupBy(fn (Event $e) => mb_strtolower(trim($e->title)).'|'.($e->format ?? self::guessFormat($e)))
            ->map(function (Collection $seances) {
                /** @var Event $first */
                $first = $seances->first();
                $format = $first->format ?? self::guessFormat($first);
                // Fiche du titre : la premiere seance qui a l'info (affiche, synopsis...).
                $pick = fn (string $attr) => $seances->first(fn (Event $e) => filled($e->{$attr}))?->{$attr};

                return [
                    'title' => $first->title,
                    'format' => $format,
                    'format_label' => Event::FORMATS[$format] ?? ucfirst($format),
                    'genre' => $pick('genre'),
                    'duration_minutes' => $pick('duration_minutes'),
                    'language' => $pick('language'),
                    'age_rating' => $pick('age_rating'),
                    'description' => $pick('description'),
                    'image_url' => $seances->first(fn (Event $e) => $e->image_url)?->image_url,
                    'price' => (float) $first->price,
                    'final_price' => (float) $seances->min(fn (Event $e) => (float) $e->final_price),
                    'currency' => $first->currency,
                    'promo' => $first->promo,
                    'next_at' => $first->starts_at?->format('Y-m-d\\TH:i:s'),
                    'showtimes' => $seances->map(function (Event $e) {
                        $left = $e->seatsLeft();

                        return [
                            'slug' => $e->slug,
                            'starts_at' => $e->starts_at?->format('Y-m-d\TH:i:s'),
                            'ends_at' => $e->ends_at?->format('Y-m-d\TH:i:s'),
                            'language' => $e->language,
                            'seats_left' => $left,
                            'sold_out' => $left === 0,
                            'price' => (float) $e->price,
                            'final_price' => (float) $e->final_price,
                            'currency' => $e->currency,
                        ];
                    })->values()->all(),
                ];
            })
            ->sortBy('next_at')
            ->values()
            ->all();
    }

    /** Seances saisies avant l'ajout du format : on le deduit de la categorie. */
    public static function guessFormat(Event $event): string
    {
        return match ($event->category) {
            'cinema' => 'film',
            'concert' => 'concert',
            default => 'spectacle',
        };
    }
}
