<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Fret\Quote;
use App\Models\Fret\QuoteRequest;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class FreightQuoteTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $over = []): array
    {
        return $over + [
            'mode' => 'air', 'origin_city' => 'Brazzaville', 'origin_country' => 'cg',
            'destination_city' => 'Paris', 'destination_country' => 'FR', 'cargo_type' => 'colis',
            'description' => 'Vetements et produits artisanaux', 'weight_kg' => 10, 'dimensions' => '60x40x40',
            'packages' => 2, 'services' => ['pickup', 'insurance', 'customs'], 'declared_value' => 500000,
            'dangerous_goods' => false,
        ];
    }

    public function test_quote_is_computed_from_the_request(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $res = $this->postJson('/api/fret/quote-requests', $this->payload())->assertCreated()
            ->assertJsonPath('status', 'DEVIS_TRANSMIS')
            ->assertJsonPath('quotes_count', 1)
            ->assertJsonPath('quotes.0.partner.name', 'MOKILI TOUR')
            ->assertJsonPath('quotes.0.is_firm', false);

        $q = $res->json('quotes.0');
        // 2 colis 60x40x40 = 0,192 m3 -> 32 kg volumetriques (> 10 kg reels) x 4500 FCFA (aerien international).
        $this->assertEquals(32, $q['chargeable_weight']);
        $labels = collect($q['lines'])->pluck('amount', 'label');
        $this->assertEquals(144000, $labels->first(fn ($v, $k) => str_starts_with($k, 'Transport aérien')));
        $this->assertEquals(7500, $labels['Enlevement a Brazzaville']);
        $this->assertEquals(7500, $labels->first(fn ($v, $k) => str_starts_with($k, 'Assurance'))); // 1,5 % de 500 000
        $this->assertEquals(45000, $labels['Formalites de dedouanement (transitaire agree)']);
        // Total = transport + dossier + services ; la douane (tiers) n'est pas comptee.
        $this->assertEquals(144000 + 10000 + 7500 + 7500 + 45000, (float) $q['total_amount']);
        $this->assertSame(5, $q['transit_days']);
    }

    public function test_quote_adapts_to_mode_cargo_and_options(): void
    {
        Sanctum::actingAs(User::factory()->create());
        // Routier national : 250 kg x 350.
        $r = $this->postJson('/api/fret/quote-requests', $this->payload(['mode' => 'route', 'destination_city' => 'Pointe-Noire', 'destination_country' => 'CG', 'weight_kg' => 250, 'dimensions' => null, 'services' => [], 'dangerous_goods' => true]))->assertCreated();
        $this->assertEquals(87500 + 5000 + 35000, (float) $r->json('quotes.0.total_amount')); // + 40 % marchandise dangereuse

        // Maritime conteneur complet 40HC.
        $c = $this->postJson('/api/fret/quote-requests', $this->payload(['mode' => 'mer', 'cargo_type' => 'conteneur', 'load_type' => 'FCL', 'container_type' => '40HC', 'weight_kg' => null, 'packages' => 1, 'services' => []]))->assertCreated();
        $this->assertEquals(3100000 + 35000, (float) $c->json('quotes.0.total_amount'));

        // Vehicule par la route vers Kinshasa.
        $v = $this->postJson('/api/fret/quote-requests', $this->payload(['mode' => 'route', 'cargo_type' => 'vehicule', 'destination_city' => 'Kinshasa', 'destination_country' => 'CD', 'weight_kg' => 1500, 'packages' => 1, 'services' => []]))->assertCreated();
        $this->assertEquals(650000 + 5000, (float) $v->json('quotes.0.total_amount'));

        // Champs obligatoires.
        $this->postJson('/api/fret/quote-requests', ['mode' => 'mer', 'load_type' => 'FCL'])->assertStatus(422)
            ->assertJsonValidationErrors(['origin_city', 'description', 'container_type']);
    }

    public function test_client_accepts_quote_then_pays_and_tracks(): void
    {
        $user = User::factory()->create();
        Sanctum::actingAs($user);
        $ref = $this->postJson('/api/fret/quote-requests', $this->payload())->json('quotes.0.reference');

        $acc = $this->postJson("/api/fret/quotes/{$ref}/accept", ['accept_terms' => true])->assertOk()
            ->assertJsonPath('order.status', 'DEVIS_ACCEPTE');
        $order = $acc->json('order.reference');
        $booking = Booking::findOrFail($acc->json('booking_id'));
        $this->assertSame([Quote::class, 'awaiting_payment'], [$booking->bookable_type, $booking->status]);

        $this->getJson('/api/fret/orders')->assertJsonPath('data.0.reference', $order);
        $this->getJson("/api/fret/orders/{$order}")->assertJsonPath('shipment.events.0.status', 'enregistre')
            ->assertJsonPath('frozen_terms.origin', 'Brazzaville (CG)');
        // Plus d'acceptation possible.
        $this->postJson("/api/fret/quotes/{$ref}/accept")->assertStatus(422);
        // Reclamation : seulement apres paiement.
        $this->postJson('/api/fret/claims', ['order_reference' => $order, 'reason' => 'retard', 'description' => 'Colis toujours pas arrive'])->assertStatus(422);

        $booking->update(['status' => 'confirmed']);
        $this->getJson("/api/fret/orders/{$order}")->assertJsonPath('status', 'PAYE');
        $this->postJson('/api/fret/claims', ['order_reference' => $order, 'reason' => 'retard', 'description' => 'Colis toujours pas arrive'])->assertCreated();
        $this->postJson("/api/fret/orders/{$order}/cancel")->assertStatus(422);

        // Le checkout web affiche le devis.
        $this->actingAs($user)->get("/checkout/{$booking->id}")->assertOk()
            ->assertInertia(fn ($p) => $p->where('booking.bookable.title', 'Fret Aérien Brazzaville -> Paris'));

        // Un autre client ne voit rien.
        Sanctum::actingAs(User::factory()->create());
        $this->getJson("/api/fret/orders/{$order}")->assertNotFound();
    }

    public function test_cancel_and_refuse(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $ref = $this->postJson('/api/fret/quote-requests', $this->payload())->json('reference');
        $q = QuoteRequest::where('reference', $ref)->firstOrFail()->quotes()->first();
        $this->postJson("/api/fret/quotes/{$q->reference}/refuse")->assertOk()->assertJsonPath('status', 'refused');

        $ref2 = $this->postJson('/api/fret/quote-requests', $this->payload())->json('quotes.0.reference');
        $order = $this->postJson("/api/fret/quotes/{$ref2}/accept")->json('order.reference');
        $this->postJson("/api/fret/orders/{$order}/cancel")->assertOk()->assertJsonPath('status', 'ANNULE')->assertJsonPath('booking_id', null);
    }

    public function test_site_flow_and_admin_revision(): void
    {
        $user = User::factory()->create();
        $this->get('/fret/devis/nouveau')->assertRedirect('/login');

        $this->actingAs($user)->get('/fret/devis/nouveau?type=document&poids=2')->assertOk()
            ->assertInertia(fn ($p) => $p->component('Fret/Devis/Create')->where('prefill.cargo_type', 'documents')->where('prefill.weight_kg', 2));
        $this->actingAs($user)->post('/fret/devis', $this->payload())->assertRedirect();
        $r = QuoteRequest::firstOrFail();
        $this->actingAs($user)->get("/fret/devis/{$r->reference}")->assertOk()
            ->assertInertia(fn ($p) => $p->component('Fret/Devis/Show')->has('request.quotes', 1));

        // Revision admin : prix ferme, nouvelle version.
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get('/admin/fret/devis')->assertOk()->assertInertia(fn ($p) => $p->where('requests.total', 1));
        $this->actingAs($admin)->post("/admin/fret/devis/{$r->reference}", [
            'lines' => [['label' => 'Transport aerien', 'kind' => 'included', 'amount' => 120000], ['label' => 'Douane', 'kind' => 'third_party', 'amount' => 0]],
            'is_firm' => true, 'transit_days' => 4,
        ])->assertRedirect()->assertSessionHas('success');
        $this->assertSame(['superseded', 'sent'], $r->quotes()->reorder('version')->pluck('status')->all());
        $v2 = $r->quotes()->where('version', 2)->first();
        $this->assertTrue($v2->is_firm);
        $this->assertEquals(120000, (float) $v2->total_amount);

        // Le client accepte sur le site -> checkout.
        $this->actingAs($user)->post("/fret/devis/{$v2->reference}/accepter")->assertSessionHasErrors('accept_terms');
        $res = $this->actingAs($user)->post("/fret/devis/{$v2->reference}/accepter", ['accept_terms' => '1']);
        $res->assertRedirect(route('checkout.show', $v2->fresh()->booking_id));
    }
}
