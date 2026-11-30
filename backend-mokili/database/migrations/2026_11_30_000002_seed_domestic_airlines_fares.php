<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Vols interieurs du Congo : Canadian Airways Congo (Canair) et Brazza Airlines,
 * a cote de Trans Air Congo, dans la grille du fournisseur "manuel".
 *
 *  - Canadian Airways Congo : Brazzaville <-> Pointe-Noire (2 vols / jour),
 *    Ouesso et Impfondo.
 *  - Brazza Airlines (Embraer 190) : Brazzaville <-> Pointe-Noire, 3 rotations / jour.
 *
 * Prix et horaires INDICATIFS (meme bareme que les autres vols interieurs) :
 * a ajuster dans /admin/vols/tarifs avec les grilles des compagnies. La
 * billetterie confirme le prix avant d'emettre le billet.
 */
return new class extends Migration
{
    public const FAMILY = 'Tarif indicatif - vols interieurs';

    /** IATA => [latitude, longitude] */
    private const AIRPORTS = [
        'BZV' => [-4.25, 15.25], 'PNR' => [-4.82, 11.89], 'OUE' => [1.62, 16.04], 'ION' => [1.59, 18.05],
    ];

    /** code => [nom, bagage soute, bagage cabine, [[depart, arrivee, heures de depart], ...]] */
    private const CARRIERS = [
        'CAC' => ['Canadian Airways Congo', '1 x 20 kg', '1 x 7 kg', [
            ['BZV', 'PNR', ['08:00', '16:30']], ['PNR', 'BZV', ['10:00', '18:30']],
            ['BZV', 'OUE', ['09:30']], ['OUE', 'BZV', ['12:00']],
            ['BZV', 'ION', ['09:00']], ['ION', 'BZV', ['11:30']],
        ]],
        'BZA' => ['Brazza Airlines', '1 x 23 kg', '1 x 8 kg', [
            ['BZV', 'PNR', ['07:00', '12:00', '17:00']], ['PNR', 'BZV', ['09:00', '14:30', '19:00']],
        ]],
    ];

    public function up(): void
    {
        if (app()->environment('testing') || ! Schema::hasTable('flight_fares')) {
            return;
        }

        $supplierId = DB::table('flight_suppliers')->where('code', 'manuel')->value('id');
        if (! $supplierId) {
            return; // grille creee par la migration des tarifs indicatifs
        }

        // Relance idempotente : on remplace uniquement cette grille.
        DB::table('flight_fares')->where('flight_supplier_id', $supplierId)->where('fare_family', self::FAMILY)->delete();

        $rows = [];
        foreach (self::CARRIERS as $code => [$name, $bag, $cabinBag, $routes]) {
            foreach ($routes as [$from, $to, $times]) {
                $km = $this->distance($from, $to);
                $minutes = (int) (ceil(((int) round($km / 700 * 60) + 20) / 5) * 5);
                foreach ($times as $time) {
                    [$h, $m] = array_map('intval', explode(':', $time));
                    $arrival = $h * 60 + $m + $minutes;
                    $rows[] = [
                        'flight_supplier_id' => $supplierId,
                        'airline_code' => $code,
                        'airline_name' => $name,
                        'flight_number' => null,
                        'origin' => $from,
                        'destination' => $to,
                        'departure_time' => $time,
                        'arrival_time' => sprintf('%02d:%02d', intdiv($arrival, 60) % 24, $arrival % 60),
                        'arrival_day_offset' => intdiv($arrival, 1440),
                        'duration_minutes' => $minutes,
                        'stops' => 0,
                        'via' => null,
                        'days_of_week' => null,
                        'valid_from' => null,
                        'valid_to' => null,
                        'cabin' => 'economy',
                        'fare_family' => self::FAMILY,
                        'base_fare' => $this->round(35000 + 70 * $km),
                        'taxes' => 15000,
                        'child_percent' => 75,
                        'infant_percent' => 10,
                        'currency' => 'XAF',
                        'baggage' => $bag,
                        'cabin_baggage' => $cabinBag,
                        'refundable' => false,
                        'changeable' => true,
                        'change_fee' => 10000,
                        'cancel_fee' => null,
                        'conditions' => "Tarif indicatif : prix, horaires et disponibilite sont confirmes par la billetterie MOKILI TOUR avant l'emission du billet.",
                        'seats_available' => null,
                        'ticketing_delay_hours' => 6,
                        'is_active' => true,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ];
                }
            }
        }

        DB::table('flight_fares')->insert($rows);
    }

    public function down(): void
    {
        if (Schema::hasTable('flight_fares')) {
            DB::table('flight_fares')->where('fare_family', self::FAMILY)->delete();
        }
    }

    private function distance(string $a, string $b): float
    {
        [$lat1, $lon1] = self::AIRPORTS[$a];
        [$lat2, $lon2] = self::AIRPORTS[$b];
        $p = M_PI / 180;
        $h = sin(($lat2 - $lat1) * $p / 2) ** 2 + cos($lat1 * $p) * cos($lat2 * $p) * sin(($lon2 - $lon1) * $p / 2) ** 2;

        return 2 * 6371 * asin(min(1, sqrt($h)));
    }

    private function round(float $amount): int
    {
        return (int) (ceil($amount / 500) * 500);
    }
};
