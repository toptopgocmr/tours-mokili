<?php

namespace App\Http\Controllers\Voyage;

use App\Http\Controllers\Controller;
use App\Models\Flights\Airport;
use App\Models\Voyage\TravelOffer;
use App\Services\Voyage\CityLocator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Carte des parcours : depuis le pays de l'utilisateur, toutes les
 * destinations et les moyens d'y aller (vol, train, bus, canot, bateau, taxi).
 *
 * GET /voyage/carte?country=CG            (pays choisi)
 * GET /voyage/carte?lat=-4.26&lng=15.24   (position du navigateur)
 */
class NetworkMapController extends Controller
{
    // Modes du site -> modes de la carte
    protected const MODES = [
        'avion' => 'vol', 'train' => 'train', 'bus' => 'bus', 'canot' => 'canot',
        'bateau' => 'bateau', 'taxi' => 'taxi', 'voiture' => 'voiture', 'combine' => 'combine',
    ];

    public function __invoke(Request $request, CityLocator $locator): JsonResponse
    {
        $country = $this->country($request);

        $data = Cache::remember("network-map:{$country}", now()->addMinutes(10), fn () => $this->build($country, $locator));

        return response()->json($data + ['countries' => $this->countries()]);
    }

    /** Pays : ?country > position GPS (aeroport le plus proche) > profil > session > Congo. */
    protected function country(Request $request): string
    {
        $cc = strtoupper((string) $request->query('country', ''));

        if (strlen($cc) !== 2 && is_numeric($request->query('lat')) && is_numeric($request->query('lng'))) {
            $lat = (float) $request->query('lat');
            $lng = (float) $request->query('lng');
            $cc = (string) Airport::query()->whereNotNull('latitude')
                ->whereBetween('latitude', [$lat - 3, $lat + 3])->whereBetween('longitude', [$lng - 3, $lng + 3])
                ->orderByRaw('(latitude - ?) * (latitude - ?) + (longitude - ?) * (longitude - ?)', [$lat, $lat, $lng, $lng])
                ->value('country_code');
        }

        $cc = strlen($cc) === 2 ? $cc : strtoupper((string) ($request->user()?->country_code ?: session('map_country', 'CG')));
        session(['map_country' => $cc]);

        return $cc;
    }

    protected function build(string $country, CityLocator $locator): array
    {
        $places = [];
        $links = [];

        $place = function (string $city, ?array $pos) use (&$places) {
            if (! $pos) {
                return null;
            }
            $key = CityLocator::key($city).'|'.$pos['country'];
            $places[$key] ??= ['key' => $key, 'city' => $city, 'country' => $pos['country'], 'lat' => round($pos['lat'], 5), 'lng' => round($pos['lng'], 5), 'modes' => []];

            return $key;
        };

        $link = function (?string $from, ?string $to, string $mode, array $extra = []) use (&$links, &$places) {
            if (! $from || ! $to || $from === $to) {
                return;
            }
            $id = "$from>$to>$mode";
            $l = $links[$id] ?? ['from' => $from, 'to' => $to, 'mode' => $mode, 'count' => 0, 'price_from' => null, 'currency' => null, 'operators' => [], 'url' => null];
            $l['count']++;
            if (isset($extra['price']) && $extra['price'] > 0 && ($l['price_from'] === null || $extra['price'] < $l['price_from'])) {
                $l['price_from'] = (int) round($extra['price']);
                $l['currency'] = $extra['currency'] ?? 'XAF';
            }
            if (! empty($extra['operator']) && ! in_array($extra['operator'], $l['operators'], true) && count($l['operators']) < 5) {
                $l['operators'][] = $extra['operator'];
            }
            $l['url'] = $extra['url'] ?? $l['url'];
            $links[$id] = $l;
            foreach ([$from, $to] as $k) {
                if (! in_array($mode, $places[$k]['modes'], true)) {
                    $places[$k]['modes'][] = $mode;
                }
            }
        };

        // 1. Trajets terrestres et fluviaux publies par les transporteurs
        $rides = TravelOffer::query()->active()
            ->where('type', '!=', 'sejour')
            ->where(fn ($w) => $w->whereNull('transport_mode')->orWhere('transport_mode', '!=', 'avion'))
            ->where('type', '!=', 'vol')
            ->where(fn ($w) => $w->whereNull('departure_at')->orWhere('departure_at', '>=', now()->subDay()))
            ->whereNotNull('origin_city')->whereNotNull('destination_city')
            ->limit(5000)
            ->get(['id', 'transport_mode', 'origin_city', 'origin_country', 'destination_city', 'destination_country', 'airline', 'price', 'discount_percent', 'promo_ends_at', 'currency']);

        foreach ($rides as $o) {
            $a = $locator->locate($o->origin_city, $o->origin_country);
            $b = $locator->locate($o->destination_city, $o->destination_country ?: $o->origin_country);
            if (! $a || ! $b || ($a['country'] !== $country && $b['country'] !== $country)) {
                continue;
            }
            $mode = self::MODES[$o->transport_mode] ?? 'bus';
            $link($place($o->origin_city, $a), $place($o->destination_city, $b), $mode, [
                'price' => (float) $o->discounted_price,
                'currency' => $o->currency,
                'operator' => $o->airline,
                'url' => '/voyage?'.http_build_query(array_filter(['type' => 'circuit', 'from' => $o->origin_city, 'destination' => $o->destination_city, 'mode' => $o->transport_mode])),
            ]);
        }

        // 2. Vols : tarifs negocies de la billetterie au depart du pays
        $airports = Airport::query()->where('country_code', $country)->whereNotNull('latitude')->pluck('iata_code')->all();
        $fares = DB::table('flight_fares')->where('is_active', true)
            ->where(fn ($w) => $w->whereIn('origin', $airports)->orWhereIn('destination', $airports))
            ->selectRaw('origin, destination, min(base_fare + taxes) as price, max(currency) as currency, max(airline_name) as airline')
            ->groupBy('origin', 'destination')->limit(400)->get();

        $flights = $fares->map(fn ($f) => [$f->origin, $f->destination, (float) $f->price, $f->currency, $f->airline]);

        // 3. Offres "vol" publiees (ville -> ville)
        TravelOffer::query()->active()->where('type', 'vol')->limit(100)
            ->get(['origin_city', 'destination_city', 'price', 'discount_percent', 'promo_ends_at', 'currency', 'airline'])
            ->each(function ($o) use (&$flights) {
                $from = Airport::query()->active()->where('city', $o->origin_city ?: 'Brazzaville')->orderByDesc('popularity')->value('iata_code');
                $to = Airport::query()->active()->where('city', $o->destination_city)->orderByDesc('popularity')->value('iata_code');
                if ($from && $to) {
                    $flights->push([$from, $to, (float) $o->discounted_price, $o->currency, $o->airline]);
                }
            });

        // 4. Aucun vol connu au depart de ce pays : grandes destinations depuis son aeroport principal
        $home = Airport::query()->active()->where('country_code', $country)->whereNotNull('latitude')
            ->orderByDesc('popularity')->orderByDesc('has_scheduled_flights')->first();
        $suggested = false;
        if ($home && ! $flights->contains(fn ($f) => in_array($f[0], $airports) || in_array($f[1], $airports))) {
            $suggested = true;
            Airport::query()->active()->where('country_code', '!=', $country)->where('popularity', '>=', 60)->whereNotNull('latitude')
                ->orderByDesc('popularity')->limit(14)->pluck('iata_code')
                ->each(fn ($to) => $flights->push([$home->iata_code, $to, 0, null, null]));
            // et les vols interieurs
            Airport::query()->active()->where('country_code', $country)->where('has_scheduled_flights', true)
                ->where('iata_code', '!=', $home->iata_code)->whereNotNull('latitude')->orderByDesc('popularity')->limit(8)->pluck('iata_code')
                ->each(fn ($to) => $flights->push([$home->iata_code, $to, 0, null, null]));
        }

        $info = Airport::query()->whereIn('iata_code', $flights->flatMap(fn ($f) => [$f[0], $f[1]])->unique()->all())
            ->whereNotNull('latitude')->get(['iata_code', 'city', 'country_code', 'latitude', 'longitude'])->keyBy('iata_code');

        foreach ($flights as [$o, $d, $price, $currency, $airline]) {
            $a = $info[$o] ?? null;
            $b = $info[$d] ?? null;
            if (! $a || ! $b) {
                continue;
            }
            $pa = $locator->locate($a->city, $a->country_code) ?? ['lat' => $a->latitude, 'lng' => $a->longitude, 'country' => $a->country_code];
            $pb = $locator->locate($b->city, $b->country_code) ?? ['lat' => $b->latitude, 'lng' => $b->longitude, 'country' => $b->country_code];
            $link($place($a->city, $pa), $place($b->city, $pb), 'vol', [
                'price' => $price,
                'currency' => $currency,
                'operator' => $airline,
                'url' => '/voyage?'.http_build_query(['type' => 'vol', 'origin' => $o, 'destination' => $d, 'from_label' => "{$a->city} ({$o})", 'to_label' => "{$b->city} ({$d})"]),
            ]);
        }

        // Point de depart : ville principale du pays
        $origin = $home ? ($locator->locate($home->city, $country) ?? ['lat' => $home->latitude, 'lng' => $home->longitude]) + ['city' => $home->city] : null;

        return [
            'country' => ['code' => $country, 'name' => $home?->country_name ?? $country],
            'origin' => $origin,
            'places' => array_values($places),
            'links' => array_values($links),
            'suggested_flights' => $suggested,
        ];
    }

    /** Pays proposes dans la liste (ceux qui ont un aeroport). */
    protected function countries(): array
    {
        return Cache::remember('network-map:countries', now()->addDay(), fn () => Airport::query()->active()
            ->select('country_code', DB::raw('max(country_name) as name'))
            ->groupBy('country_code')->orderBy('name')->get()
            ->map(fn ($c) => ['code' => $c->country_code, 'name' => $c->name ?: $c->country_code])->all());
    }
}
