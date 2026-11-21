<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Programme des cinemas et salles de spectacle : chaque seance (film, serie,
 * spectacle, concert) est un evenement de la billetterie, rattache a la fiche
 * de la salle (businesses) pour s'afficher sur sa page, site et app.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->foreignId('business_id')->nullable()->after('organizer_id')->constrained('businesses')->nullOnDelete();
            $table->string('format', 20)->nullable()->after('category'); // film, serie, spectacle, concert
            $table->string('genre', 80)->nullable()->after('format');
            $table->unsignedSmallInteger('duration_minutes')->nullable()->after('genre');
            $table->string('language', 20)->nullable()->after('duration_minutes'); // VF, VOSTFR...
            $table->string('age_rating', 10)->nullable()->after('language'); // Tous publics, -12, -16...
            $table->index(['business_id', 'starts_at']);
        });
    }

    public function down(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->dropIndex(['business_id', 'starts_at']);
            $table->dropConstrainedForeignId('business_id');
            $table->dropColumn(['format', 'genre', 'duration_minutes', 'language', 'age_rating']);
        });
    }
};
