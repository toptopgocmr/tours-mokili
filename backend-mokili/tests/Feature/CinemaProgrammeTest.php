<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\Divertissement\Event;
use App\Models\Guide\Business;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CinemaProgrammeTest extends TestCase
{
    use RefreshDatabase;

    private function cinema(): Business
    {
        return Business::create(['name' => 'CanalOlympia Test', 'category' => 'cinema', 'city' => 'Pointe-Noire', 'country' => 'CG', 'is_active' => true]);
    }

    private function addProgramme(Business $cinema, array $times, int $capacity = 0): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->post("/admin/partenaires/{$cinema->id}/programme", [
            'title' => 'Le Grand Fleuve', 'format' => 'film', 'genre' => 'Drame', 'duration_minutes' => 110,
            'language' => 'VF', 'price' => 3000, 'currency' => 'XAF', 'capacity' => $capacity,
            'showtimes' => $times,
        ])->assertRedirect()->assertSessionHas('success');
    }

    public function test_admin_adds_a_film_with_several_showtimes(): void
    {
        $cinema = $this->cinema();
        $day = Event::localNow()->addDay()->format('Y-m-d');
        $this->addProgramme($cinema, ["{$day}T14:00", "{$day}T17:00", "{$day}T17:00", "{$day}T20:30"]);

        $this->assertSame(3, Event::where('business_id', $cinema->id)->count()); // doublon ignore
        $e = Event::where('business_id', $cinema->id)->orderBy('starts_at')->first();
        $this->assertSame(['cinema', 'film', 'published', $cinema->name], [$e->category, $e->format, $e->status, $e->venue]);
        $this->assertSame('15:50', $e->ends_at->format('H:i'));

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->get("/admin/partenaires/{$cinema->id}/programme")->assertOk()
            ->assertInertia(fn ($p) => $p->component('Admin/Partners/Programme')->has('seances', 3));

        // Pas de programme pour un hotel.
        $hotel = Business::create(['name' => 'Hotel Test', 'category' => 'hotel', 'city' => 'Brazzaville', 'is_active' => true]);
        $this->actingAs($admin)->get("/admin/partenaires/{$hotel->id}/programme")->assertNotFound();
    }

    public function test_programme_is_shown_on_site_and_api(): void
    {
        $cinema = $this->cinema();
        $day = Event::localNow()->addDay()->format('Y-m-d');
        $this->addProgramme($cinema, ["{$day}T14:00", "{$day}T20:30"], 50);

        $this->get('/partenaires/'.$cinema->slug)->assertOk()
            ->assertInertia(fn ($p) => $p->component('Partners/Show')
                ->has('programme', 1)
                ->where('programme.0.title', 'Le Grand Fleuve')
                ->has('programme.0.showtimes', 2)
                ->where('programme.0.showtimes.0.seats_left', 50));

        $this->getJson('/api/partners/'.$cinema->slug)->assertOk()
            ->assertJsonPath('has_programme', true)
            ->assertJsonPath('programme.0.format_label', 'Film')
            ->assertJsonPath('programme.0.showtimes.1.starts_at', "{$day}T20:30:00");

        // Seance passee : plus au programme.
        Event::where('business_id', $cinema->id)->first()->update(['starts_at' => Event::localNow()->subHours(2)]);
        $this->getJson('/api/partners/'.$cinema->slug)->assertJsonCount(1, 'programme.0.showtimes');
    }

    public function test_buying_tickets_on_site_and_app_respects_capacity(): void
    {
        $cinema = $this->cinema();
        $day = Event::localNow()->addDay()->format('Y-m-d');
        $this->addProgramme($cinema, ["{$day}T20:30"], 5);
        $event = Event::where('business_id', $cinema->id)->firstOrFail();

        $this->get('/divertissement/'.$event->slug)->assertOk()
            ->assertInertia(fn ($p) => $p->component('Divertissement/Show')->where('seatsLeft', 5)->where('onSale', true)->where('venue.slug', $cinema->slug));

        // Site : 3 billets -> checkout.
        $client = User::factory()->create();
        $res = $this->actingAs($client)->post("/divertissement/{$event->slug}/billets", ['quantity' => 3]);
        $booking = Booking::firstOrFail();
        $res->assertRedirect(route('checkout.show', $booking));
        $this->assertSame(['9000.00', 3], [$booking->total_amount, $booking->quantity]);

        // App : il ne reste que 2 places.
        Sanctum::actingAs(User::factory()->create());
        $this->postJson("/api/divertissement/events/{$event->slug}/book", ['quantity' => 3])->assertStatus(422)->assertJsonValidationErrors('quantity');
        $this->postJson("/api/divertissement/events/{$event->slug}/book", ['quantity' => 2])->assertCreated()->assertJsonPath('total_amount', '6000.00');
        $this->getJson("/api/divertissement/events/{$event->slug}")->assertJsonPath('seats_left', 0);

        // Une reservation non payee depuis plus de 30 min libere ses places.
        Booking::query()->update(['created_at' => now()->subHour()]);
        $this->assertSame(5, $event->fresh()->seatsLeft());
    }

    public function test_deleting_showtimes_keeps_sold_ones_hidden(): void
    {
        $cinema = $this->cinema();
        $day = Event::localNow()->addDays(2)->format('Y-m-d');
        $this->addProgramme($cinema, ["{$day}T14:00", "{$day}T20:30"]);
        [$a, $b] = Event::where('business_id', $cinema->id)->orderBy('starts_at')->get()->all();
        Booking::create(['user_id' => User::factory()->create()->id, 'bookable_type' => Event::class, 'bookable_id' => $b->id, 'quantity' => 1, 'unit_price' => 3000, 'total_amount' => 3000, 'currency' => 'XAF', 'status' => 'confirmed']);

        $admin = User::factory()->create(['role' => 'admin']);
        $this->actingAs($admin)->post("/admin/partenaires/{$cinema->id}/programme/supprimer", ['ids' => [$a->id, $b->id]])->assertRedirect();

        $this->assertNull(Event::find($a->id));
        $this->assertFalse($b->fresh()->is_active);
        $this->getJson('/api/partners/'.$cinema->slug)->assertJsonCount(0, 'programme');
    }

    public function test_venue_showtimes_stay_on_the_venue_card_in_tourisme(): void
    {
        $cinema = $this->cinema();
        $day = Event::localNow()->addDay()->format('Y-m-d');
        $this->addProgramme($cinema, ["{$day}T14:00", "{$day}T20:30"]);

        $this->get('/divertissement?tab=cinema')->assertOk()
            ->assertInertia(fn ($p) => $p->where('cards.data', fn ($cards) => collect($cards)->firstWhere('business_id', $cinema->id)['has_tickets'] === true
                && collect($cards)->where('title', 'Le Grand Fleuve')->isEmpty()));

        $api = $this->getJson('/api/tourisme?tab=cinema')->assertOk()->json();
        $this->assertNotContains('Le Grand Fleuve', collect($api['items']['data'] ?? $api['data'] ?? [])->pluck('title')->all());
    }
}
