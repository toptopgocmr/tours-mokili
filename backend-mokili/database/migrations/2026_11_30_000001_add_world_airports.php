<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Migration de donnees (Railway ne lance que les migrations) : tous les
// aeroports du monde ayant un code IATA (8 800 aeroports, 236 pays), avec
// coordonnees GPS pour la carte des parcours.
// Source : OurAirports (domaine public) -> database/data/world_airports.json
//
// Les aeroports deja presents (liste MOKILI TOUR) gardent leur nom, ville,
// pays et popularite : on leur ajoute seulement les coordonnees.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('airports', function (Blueprint $table) {
            if (! Schema::hasColumn('airports', 'latitude')) {
                $table->decimal('latitude', 9, 6)->nullable()->after('timezone');
                $table->decimal('longitude', 9, 6)->nullable()->after('latitude');
            }
            if (! Schema::hasColumn('airports', 'airport_type')) {
                // large | medium | small
                $table->string('airport_type', 10)->nullable()->after('longitude');
                // Vols commerciaux reguliers
                $table->boolean('has_scheduled_flights')->default(false)->after('airport_type');
            }
        });

        $data = json_decode(file_get_contents(database_path('data/world_airports.json')), true);
        $now = now();

        // Noms de pays deja utilises sur le site (ex. "Congo", "RD Congo") : on les garde.
        $countryNames = DB::table('airports')->whereNotNull('country_name')
            ->pluck('country_name', 'country_code')->all();
        $existing = DB::table('airports')->pluck('iata_code')->flip()->all();

        $popularity = fn (string $type, int $scheduled) => $scheduled
            ? (['large' => 20, 'medium' => 12, 'small' => 6][$type] ?? 6)
            : (['large' => 4, 'medium' => 2, 'small' => 1][$type] ?? 1);

        $insert = [];
        foreach ($data['rows'] as [$iata, $name, $city, $cc, $countryName, $tz, $lat, $lng, $type, $scheduled]) {
            $geo = [
                'latitude' => $lat,
                'longitude' => $lng,
                'airport_type' => $type,
                'has_scheduled_flights' => (bool) $scheduled,
            ];

            if (isset($existing[$iata])) {
                DB::table('airports')->where('iata_code', $iata)->update($geo + ['updated_at' => $now]);
                continue;
            }

            $insert[] = $geo + [
                'iata_code' => $iata,
                'name' => $name,
                'city' => $city ?: $name,
                'country_code' => $cc,
                'country_name' => $countryNames[$cc] ?? $countryName,
                'timezone' => $tz,
                'is_active' => true,
                'popularity' => $popularity($type, (int) $scheduled),
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk($insert, 500) as $chunk) {
            DB::table('airports')->insertOrIgnore($chunk);
        }
    }

    public function down(): void
    {
        // Les aeroports ajoutes ici ont une popularite <= 20 et n'etaient pas
        // dans la liste d'origine (popularite >= 30) : on les retire.
        DB::table('airports')->whereNotNull('airport_type')->where('popularity', '<=', 20)->delete();

        Schema::table('airports', function (Blueprint $table) {
            $table->dropColumn(['latitude', 'longitude', 'airport_type', 'has_scheduled_flights']);
        });
    }
};
