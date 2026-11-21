<?php

namespace Tests\Feature;

use App\Models\Guide\Business;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Voiture > Taxi : taxis, VTC et chauffeurs prives (site + app mobile). */
class VoitureTaxiTest extends TestCase
{
    use RefreshDatabase;

    public function test_taxi_tab_lists_taxi_companies_only(): void
    {
        $taxi = Business::create(['name' => 'Taxi Express', 'category' => 'taxi_vtc', 'city' => 'Brazzaville', 'services' => ['Taxi', 'Transfert aeroport'], 'website' => 'https://example.org', 'is_active' => true]);
        $vtc = Business::create(['name' => 'VTC Prestige', 'category' => 'taxi_vtc', 'city' => 'Pointe-Noire', 'services' => ['VTC', 'Chauffeur prive'], 'is_active' => true]);
        Business::create(['name' => 'Garage Central', 'category' => 'garage', 'city' => 'Brazzaville', 'services' => ['Vidange'], 'is_active' => true]);

        $this->get('/voiture?type=taxi')->assertOk()->assertInertia(fn ($p) => $p->component('Voiture/Index')
            ->where('offerTypes.taxi', 'Taxi')
            ->where('garages', fn ($g) => collect($g)->pluck('id')->contains($taxi->id) && collect($g)->pluck('id')->contains($vtc->id) && ! collect($g)->pluck('name')->contains('Garage Central') && collect($g)->every(fn ($b) => $b['category'] === 'taxi_vtc'))
            ->where('taxiServices', fn ($s) => collect($s)->contains('Transfert aeroport')));

        $this->get('/voiture?type=taxi&q=Transfert aeroport')->assertOk()->assertInertia(fn ($p) => $p
            ->where('garages', fn ($g) => collect($g)->pluck('id')->contains($taxi->id) && ! collect($g)->pluck('id')->contains($vtc->id)));

        $this->get('/voiture?type=taxi&city=Pointe-Noire')->assertOk()->assertInertia(fn ($p) => $p
            ->where('garages', fn ($g) => collect($g)->pluck('id')->contains($vtc->id) && ! collect($g)->pluck('id')->contains($taxi->id)));
    }

    public function test_mobile_api_taxis(): void
    {
        Business::create(['name' => 'Taxi Express', 'category' => 'taxi_vtc', 'city' => 'Brazzaville', 'services' => ['Taxi'], 'is_active' => true]);
        Business::create(['name' => 'Garage Central', 'category' => 'garage', 'city' => 'Brazzaville', 'services' => ['Vidange'], 'is_active' => true]);

        $this->getJson('/api/voiture/taxis?city=Brazzaville')->assertOk()
            ->assertJsonFragment(['name' => 'Taxi Express'])
            ->assertJsonMissing(['name' => 'Garage Central'])
            ->assertJsonFragment(['services' => config('catalogue.voiture.taxi_services')]);

        $this->getJson('/api/voiture/meta')->assertOk()->assertJsonPath('taxi_services.0', 'Taxi');
    }
}
