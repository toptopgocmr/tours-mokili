<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tables "fret_*" : les noms freight_quote_requests / freight_quotes /
 * freight_claims existent deja en production (ancienne version du module,
 * schema different) et ne sont pas reutilises.
 *
 * FRET : demande de devis (ce que le client veut envoyer), devis calcule
 * automatiquement d'apres la demande puis revise par l'equipe MOKILI TOUR,
 * commande (devis accepte -> reservation + suivi) et reclamations.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fret_demandes_devis', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 20)->unique();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('freight_offer_id')->nullable()->constrained('freight_offers')->nullOnDelete();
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
            $table->foreignId('quote_request_id')->constrained('fret_demandes_devis')->cascadeOnDelete();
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
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            // Commande (devis accepte).
            $table->string('order_reference', 20)->nullable()->unique();
            $table->foreignId('booking_id')->nullable()->constrained('bookings')->nullOnDelete();
            $table->foreignId('shipment_id')->nullable()->constrained('freight_shipments')->nullOnDelete();
            $table->timestamp('accepted_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->text('pickup_instructions')->nullable();
            $table->timestamps();
        });

        Schema::create('fret_reclamations', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 20)->unique();
            $table->foreignId('quote_id')->constrained('fret_devis')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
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
