<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tables "fret_*" : les noms freight_quote_requests / freight_quotes /
 * freight_claims existent deja en production (ancienne version du module,
 * schema different) et ne sont pas reutilises.
 *
 * Pas de cles etrangeres au niveau MySQL (colonnes indexees) : une premiere
 * tentative en production avait echoue apres la creation des tables (MySQL
 * n'annule pas un CREATE TABLE), ce qui bloquait les deploiements suivants.
 * La migration supprime d'abord ces tables vides laissees par cet echec.
 *
 * FRET : demande de devis (ce que le client veut envoyer), devis calcule
 * automatiquement d'apres la demande puis revise par l'equipe MOKILI TOUR,
 * commande (devis accepte -> reservation + suivi) et reclamations.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::disableForeignKeyConstraints();
        foreach (['fret_reclamations', 'fret_devis', 'fret_demandes_devis'] as $t) {
            if (Schema::hasTable($t) && DB::table($t)->count() === 0) {
                Schema::drop($t);
            }
        }
        Schema::enableForeignKeyConstraints();

        Schema::create('fret_demandes_devis', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 20)->unique();
            $table->unsignedBigInteger('user_id')->index();
            $table->unsignedBigInteger('freight_offer_id')->nullable()->index();
            $table->string('mode', 10); // air, mer, route
            $table->string('origin_city');
            $table->string('origin_country', 2);
            $table->string('destination_city');
            $table->string('destination_country', 2);
            $table->string('cargo_type', 20); // documents, colis, marchandises, vehicule, conteneur
            $table->text('description');
            $table->decimal('weight_kg', 12, 2)->nullable();
            $table->decimal('volume_m3', 10, 3)->nullable();
            $table->string('dimensions', 120)->nullable(); // LxlxH cm
            $table->unsignedInteger('packages')->nullable();
            $table->string('load_type', 3)->nullable(); // LCL / FCL (maritime)
            $table->string('container_type', 10)->nullable(); // 20GP, 40GP, 40HC
            $table->decimal('declared_value', 14, 2)->nullable();
            $table->date('desired_pickup_date')->nullable();
            $table->json('services')->nullable(); // pickup, packing, insurance, customs, storage, delivery
            $table->boolean('dangerous_goods')->default(false);
            $table->string('contact_name')->nullable();
            $table->string('contact_phone', 40)->nullable();
            $table->string('status', 20)->default('DEMANDE_ENVOYEE'); // DEVIS_TRANSMIS, DEVIS_ACCEPTE, ANNULE
            $table->timestamps();
        });

        Schema::create('fret_devis', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 20)->unique();
            $table->unsignedBigInteger('quote_request_id')->index();
            $table->unsignedSmallInteger('version')->default(1);
            $table->string('status', 12)->default('sent'); // sent, accepted, refused, expired, superseded
            $table->json('lines');
            $table->decimal('total_amount', 14, 2);
            $table->string('currency', 3)->default('XAF');
            $table->decimal('chargeable_weight', 12, 2)->nullable();
            $table->boolean('is_firm')->default(false); // false = estimation automatique
            $table->boolean('is_automatic')->default(true);
            $table->unsignedSmallInteger('transit_days')->nullable();
            $table->date('valid_until');
            $table->text('conditions')->nullable();
            $table->text('exclusions')->nullable();
            $table->unsignedBigInteger('created_by')->nullable();
            // Commande (devis accepte).
            $table->string('order_reference', 20)->nullable()->unique();
            $table->unsignedBigInteger('booking_id')->nullable()->index();
            $table->unsignedBigInteger('shipment_id')->nullable()->index();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->text('pickup_instructions')->nullable();
            $table->timestamps();
        });

        Schema::create('fret_reclamations', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 20)->unique();
            $table->unsignedBigInteger('quote_id')->index();
            $table->unsignedBigInteger('user_id')->index();
            $table->string('reason', 20);
            $table->text('description');
            $table->string('status', 20)->default('ouverte');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fret_reclamations');
        Schema::dropIfExists('fret_devis');
        Schema::dropIfExists('fret_demandes_devis');
    }
};
