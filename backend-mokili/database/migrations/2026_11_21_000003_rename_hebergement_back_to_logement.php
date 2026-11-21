<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// La rubrique reprend son nom "Logement" (site et app). Adresse /logement
// inchangee ; /hebergement reste redirigee vers /logement.
return new class extends Migration
{
    public function up(): void
    {
        DB::table('service_categories')->where('slug', 'logement')->update(['name' => 'Logement', 'updated_at' => now()]);
    }

    public function down(): void
    {
        DB::table('service_categories')->where('slug', 'logement')->update(['name' => 'Hébergement', 'updated_at' => now()]);
    }
};
