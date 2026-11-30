<?php

namespace App\Services\Voyage;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Coordonnees GPS d'une ville a partir de son nom (pour la carte des parcours).
 *
 * Index construit depuis database/data/world_airports.json (villes desservies
 * par un aeroport, partout dans le monde) + centres-villes et localites du
 * Congo sans aeroport (coordonnees approximatives, a affiner si besoin).
 */
class CityLocator
{
    /** Centres-villes (prioritaires sur la position de l'aeroport). [lat, lng, pays] */
    public const PLACES = [
        'Brazzaville' => [-4.2634, 15.2429, 'CG'],
        'Pointe-Noire' => [-4.7761, 11.8635, 'CG'],
        'Dolisie' => [-4.1989, 12.6666, 'CG'],
        'Nkayi' => [-4.1833, 13.2833, 'CG'],
        'Kinkala' => [-4.3614, 14.7633, 'CG'],
        'Madingou' => [-4.1536, 13.5500, 'CG'],
        'Loutete' => [-4.2900, 13.8700, 'CG'],
        'Mindouli' => [-4.2700, 14.3600, 'CG'],
        'Mossaka' => [-1.2233, 16.7958, 'CG'],
        'Ngo' => [-2.4889, 15.7461, 'CG'],
        'Oyo' => [-1.1600, 15.9700, 'CG'],
        'Owando' => [-0.4819, 15.8999, 'CG'],
        'Kinshasa' => [-4.3217, 15.3125, 'CD'],
        'Matadi' => [-5.8167, 13.4500, 'CD'],
        'Douala' => [4.0511, 9.7679, 'CM'],
        'Yaounde' => [3.8480, 11.5021, 'CM'],
        'Libreville' => [0.4162, 9.4673, 'GA'],
        'Marseille' => [43.2965, 5.3698, 'FR'],
    ];

    /** Noms francais -> noms du fichier (anglais) */
    public const ALIASES = [
        'Bruxelles' => 'Brussels', 'Anvers' => 'Antwerp', 'Londres' => 'London', 'Geneve' => 'Geneva',
        'Le Caire' => 'Cairo', 'Pekin' => 'Beijing', 'Moscou' => 'Moscow', 'Rome' => 'Rome', 'Lisbonne' => 'Lisbon',
        'Bale' => 'Basel', 'Varsovie' => 'Warsaw', 'Vienne' => 'Vienna', 'Munich' => 'Munich', 'Le Cap' => 'Cape Town',
        'Addis-Abeba' => 'Addis Ababa', 'Alger' => 'Algiers', 'Tripoli' => 'Tripoli', 'Koweit' => 'Kuwait City',
        'Dubai' => 'Dubai', 'Doha' => 'Doha', 'Istanbul' => 'Istanbul', 'Canton' => 'Guangzhou', 'Bombay' => 'Mumbai',
        'Sao Paulo' => 'São Paulo', 'Mexico' => 'Mexico City', 'Montreal' => 'Montréal', 'La Havane' => 'Havana',
        'Yaounde' => 'Yaoundé', 'Lome' => 'Lomé', 'Djeddah' => 'Jeddah', 'Riyad' => 'Riyadh', 'Athenes' => 'Athens',
    ];

    protected ?array $index = null;

    /** @return array{lat: float, lng: float, country: string}|null */
    public function locate(?string $city, ?string $countryHint = null): ?array
    {
        if (! $city || ! trim($city)) {
            return null;
        }

        $key = self::key($city);
        $candidates = $this->index()[$key] ?? null;

        // "Brazzaville - Gare centrale", "Pointe-Noire (Tie-Tie)" : on garde le nom de ville.
        if (! $candidates) {
            $short = self::key(preg_split('/\s[-–(,]\s?|\(/u', $city)[0] ?? $city);
            $candidates = $this->index()[$short] ?? null;
        }
        if (! $candidates) {
            return null;
        }

        $hint = $countryHint ? strtoupper($countryHint) : null;
        if ($hint && isset($candidates[$hint])) {
            $best = $candidates[$hint];
        } else {
            uasort($candidates, fn ($a, $b) => $b['score'] <=> $a['score']);
            $best = reset($candidates);
        }

        return ['lat' => $best['lat'], 'lng' => $best['lng'], 'country' => $best['country']];
    }

    public static function key(string $city): string
    {
        return trim(preg_replace('/[^a-z0-9]+/', ' ', Str::lower(Str::ascii($city))));
    }

    /** nom normalise => [pays => [lat, lng, country, score]] */
    protected function index(): array
    {
        if ($this->index !== null) {
            return $this->index;
        }

        $file = database_path('data/world_airports.json');

        return $this->index = Cache::rememberForever('city-locator:'.@filemtime($file).':'.md5(json_encode(self::PLACES)), function () use ($file) {
            $index = [];
            $data = json_decode((string) @file_get_contents($file), true) ?: ['rows' => []];

            foreach ($data['rows'] as [$iata, $name, $city, $cc, $countryName, $tz, $lat, $lng, $type, $scheduled]) {
                $score = ($scheduled ? 10 : 0) + (['large' => 3, 'medium' => 2, 'small' => 1][$type] ?? 0);
                $k = self::key($city ?: $name);
                if (! isset($index[$k][$cc]) || $index[$k][$cc]['score'] < $score) {
                    $index[$k][$cc] = ['lat' => (float) $lat, 'lng' => (float) $lng, 'country' => $cc, 'score' => $score];
                }
                // Nom de l'aeroport = souvent le nom de la ville (ex. "Brussels" a Zaventem)
                $n = self::key($name);
                if ($n !== $k && (! isset($index[$n][$cc]) || $index[$n][$cc]['score'] < $score - 5)) {
                    $index[$n][$cc] = ['lat' => (float) $lat, 'lng' => (float) $lng, 'country' => $cc, 'score' => $score - 5];
                }
            }

            // Noms de villes du site, en francais (ex. "Bruxelles", "Le Caire") : table airports.
            try {
                foreach (DB::table('airports')->whereNotNull('latitude')->where('popularity', '>=', 30)
                    ->get(['city', 'country_code', 'latitude', 'longitude']) as $a) {
                    $index[self::key($a->city)][$a->country_code] = ['lat' => (float) $a->latitude, 'lng' => (float) $a->longitude, 'country' => $a->country_code, 'score' => 50];
                }
            } catch (\Throwable) {
                // table absente (tests) : on garde l'index du fichier
            }

            foreach (self::ALIASES as $fr => $en) {
                foreach ($index[self::key($en)] ?? [] as $cc => $pos) {
                    $index[self::key($fr)][$cc] ??= $pos;
                }
            }

            foreach (self::PLACES as $city => [$lat, $lng, $cc]) {
                $index[self::key($city)][$cc] = ['lat' => $lat, 'lng' => $lng, 'country' => $cc, 'score' => 100];
            }

            return $index;
        });
    }
}
