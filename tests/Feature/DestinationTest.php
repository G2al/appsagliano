<?php

namespace Tests\Feature;

use App\Filament\Resources\DestinationResource;
use App\Filament\Resources\DestinationResource\Pages\CreateDestination;
use App\Filament\Resources\DestinationResource\Pages\EditDestination;
use App\Filament\Resources\DestinationResource\Pages\ListDestinations;
use App\Models\Destination;
use App\Models\Platform;
use App\Models\Trip;
use App\Models\User;
use App\Models\Vehicle;
use Database\Seeders\DestinationSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\Concerns\FakesOpenRouteService;
use Tests\TestCase;

class DestinationTest extends TestCase
{
    use FakesOpenRouteService;
    use RefreshDatabase;

    private function worker(): User
    {
        return User::factory()->create(['role' => 'worker', 'is_approved' => true]);
    }

    private function destination(array $overrides = []): Destination
    {
        return Destination::query()->create(array_merge([
            'name' => 'Roma 1', 'city' => 'Roma', 'address' => 'Via Diego Angeli 112',
        ], $overrides));
    }

    public function test_catalog_requires_authentication_and_completed_onboarding(): void
    {
        $this->getJson('/api/destinations')->assertUnauthorized();
        $this->postJson('/api/destinations', [])->assertUnauthorized();
        Sanctum::actingAs(User::factory()->create(['role' => 'worker', 'is_approved' => false]));
        $this->getJson('/api/destinations')->assertForbidden();
        $this->postJson('/api/destinations', [])->assertForbidden();
    }

    public function test_catalog_is_sorted_and_searchable_by_reference_city_or_street(): void
    {
        $this->destination();
        $this->destination(['name' => 'Fondi 1', 'city' => 'Fondi', 'address' => 'Via Fabio Filzi 60']);
        Sanctum::actingAs($this->worker());

        $this->getJson('/api/destinations')->assertOk()->assertJsonCount(2)
            ->assertJsonPath('0.name', 'Fondi 1')
            ->assertJsonPath('1.full_address', 'Via Diego Angeli 112, Roma, Italia');

        foreach (['Roma 1', 'Roma', 'Diego Angeli'] as $search) {
            $this->getJson('/api/destinations?search='.urlencode($search))
                ->assertOk()->assertJsonCount(1)->assertJsonPath('0.name', 'Roma 1');
        }
        $this->getJson('/api/destinations?search=inesistente')->assertOk()->assertExactJson([]);
    }

    public function test_worker_can_save_a_new_destination_but_not_duplicate_an_address(): void
    {
        Sanctum::actingAs($this->worker());
        $payload = ['name' => ' Roma 1 ', 'city' => ' Roma ', 'address' => ' Via Diego Angeli 112 '];
        $this->postJson('/api/destinations', $payload)->assertCreated()
            ->assertJsonPath('name', 'Roma 1')
            ->assertJsonPath('full_address', 'Via Diego Angeli 112, Roma, Italia');
        $this->postJson('/api/destinations', $payload)->assertUnprocessable()
            ->assertJsonValidationErrors('address');
        $this->postJson('/api/destinations', ['name' => ' ', 'city' => '', 'address' => ''])
            ->assertUnprocessable()->assertJsonValidationErrors(['name', 'city', 'address']);
        $this->assertDatabaseCount('destinations', 1);
    }

    public function test_other_roles_cannot_create_catalog_entries(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'supplier', 'is_approved' => true]));
        $this->postJson('/api/destinations', [
            'name' => 'Roma', 'city' => 'Roma', 'address' => 'Via Roma 1',
        ])->assertForbidden();
    }

    public function test_seeder_is_repeatable_and_preserves_manual_corrections(): void
    {
        $this->seed(DestinationSeeder::class);
        $this->assertDatabaseCount('destinations', 36);
        $destination = Destination::query()->where('name', 'Roma 1')->firstOrFail();
        $destination->update(['name' => 'Roma deposito', 'address' => 'Via corretta 2']);
        $this->seed(DestinationSeeder::class);
        $this->assertDatabaseCount('destinations', 36);
        $this->assertSame('Via corretta 2', $destination->fresh()->address);
        $this->assertTrue(Destination::query()->where('name', 'Campobasso 2')->firstOrFail()->needs_review);
    }

    public function test_selected_addresses_work_for_preview_create_and_update_in_order(): void
    {
        $this->fakeOpenRouteServiceSuccess();
        Storage::fake('public');
        Sanctum::actingAs($this->worker());
        $destination = $this->destination();
        $platform = Platform::query()->create(['name' => 'Deposito']);
        $platform->addresses()->create(['address' => 'Via Roma 1, Bari']);
        $vehicle = Vehicle::query()->create(['name' => 'Camion', 'plate' => 'DEST001', 'current_km' => 0]);
        $destinations = [$destination->full_address, 'Via Milano 2, Napoli'];

        $this->postJson('/api/trips/calculate-distance', [
            'platform_id' => $platform->id, 'destinations' => $destinations,
        ])->assertOk()->assertJsonPath('distance_status', 'calculated');
        Http::assertSent(fn ($request) => str_contains($request->url(), '/pelias/')
            && $request['text'] === $destination->full_address);

        $payload = [
            'date' => '2026-12-01 09:00:00', 'platform_id' => $platform->id,
            'vehicle_id' => $vehicle->id, 'destinations' => $destinations,
            'goods_type' => 'secco', 'delivery_note_number' => '1',
            'attachment' => UploadedFile::fake()->create('bolla.pdf', 1, 'application/pdf'),
        ];
        $this->post('/api/trips', $payload)->assertCreated();
        $trip = Trip::query()->firstOrFail();
        $this->assertSame($destinations, $trip->destinations);
        unset($payload['attachment']);
        $payload['destinations'] = array_reverse($destinations);
        $this->putJson('/api/trips/'.$trip->id, $payload)->assertOk();
        $this->assertSame(array_reverse($destinations), $trip->fresh()->destinations);

        $destination->delete();
        $this->assertSame(array_reverse($destinations), $trip->fresh()->destinations);
    }

    public function test_panel_can_manage_destinations_with_trip_module_permissions(): void
    {
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->create(['role' => 'admin', 'is_approved' => true]));
        Livewire::test(CreateDestination::class)->fillForm([
            'name' => 'Roma 1', 'city' => 'Roma', 'address' => 'Via Diego Angeli 112',
        ])->call('create')->assertHasNoFormErrors();
        $destination = Destination::query()->firstOrFail();
        Livewire::test(ListDestinations::class)->assertSuccessful()->assertCanSeeTableRecords([$destination]);
        Livewire::test(EditDestination::class, ['record' => $destination->id])->fillForm([
            'address' => 'Via Diego Angeli 114',
        ])->call('save')->assertHasNoFormErrors();
        $this->assertSame('Via Diego Angeli 114', $destination->fresh()->address);

        $this->actingAs($this->worker());
        $this->assertFalse(DestinationResource::canViewAny());
        $this->assertFalse(DestinationResource::canCreate());
    }
}
