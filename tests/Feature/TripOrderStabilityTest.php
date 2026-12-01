<?php

namespace Tests\Feature;

use App\Filament\Resources\TripResource\Pages\EditTrip;
use App\Livewire\TripScheduleEditor;
use App\Models\Filiale;
use App\Models\Platform;
use App\Models\Trip;
use App\Models\User;
use App\Models\Vehicle;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class TripOrderStabilityTest extends TestCase
{
    use RefreshDatabase;

    private function makeFilialeWithPrices(): Filiale
    {
        $platform = Platform::query()->firstOrCreate(['name' => 'MD']);
        $goodsType = $platform->goodsTypes()->firstOrCreate(['name' => 'Secco']);
        $filiale = Filiale::query()->create([
            'platform_id' => $platform->id,
            'goods_type_id' => $goodsType->id,
            'name' => 'Filiale Nord',
            'codice' => 'FN01',
        ]);

        $filiale->prices()->create(['trip_order' => 1, 'price' => 5, 'owner_price' => 10]);
        $filiale->prices()->create(['trip_order' => 2, 'price' => 20, 'owner_price' => 30]);

        return $filiale;
    }

    public function test_editing_unrelated_fields_does_not_shift_trip_order_or_price(): void
    {
        $driver = User::factory()->create(['role' => 'worker', 'is_approved' => true]);
        $filiale = $this->makeFilialeWithPrices();
        $vehicle = Vehicle::query()->create(['name' => 'Camion', 'plate' => 'VL001AA', 'current_km' => 0, 'maintenance_km' => 0]);
        $date = now()->startOfMonth()->addDays(2);

        $trip1 = Trip::query()->create([
            'user_id' => $driver->id,
            'filiale_id' => $filiale->id,
            'vehicle_id' => $vehicle->id,
            'date' => $date,
            'trip_order' => 1,
            'delivery_note_number' => '101',
            'price' => 5,
            'owner_price' => 10,
        ]);

        Trip::query()->create([
            'user_id' => $driver->id,
            'filiale_id' => $filiale->id,
            'vehicle_id' => $vehicle->id,
            'date' => $date->copy()->addHour(),
            'trip_order' => 2,
            'delivery_note_number' => '102',
            'price' => 20,
            'owner_price' => 30,
        ]);

        $admin = User::factory()->create(['role' => 'admin', 'is_approved' => true]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($admin);

        // Modifico solo gli scarichi del primo viaggio: l'ordine e il prezzo base non devono cambiare.
        Livewire::test(EditTrip::class, ['record' => $trip1->id])
            ->fillForm([
                'user_id' => $driver->id,
                'date' => $date,
                'delivery_note_number' => '101',
                'vehicle_id' => $vehicle->id,
                'platform_id' => $filiale->platform_id,
                'goods_type_id' => $filiale->goods_type_id,
                'filiale_id' => $filiale->id,
                'scarichi' => 5,
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $trip1->refresh();
        $this->assertSame(1, $trip1->trip_order);
        $this->assertSame('5.00', $trip1->price);
    }

    public function test_reviewer_can_explicitly_swap_trip_order_and_prices_recompute(): void
    {
        $driver = User::factory()->create(['role' => 'worker', 'is_approved' => true]);
        $filiale = $this->makeFilialeWithPrices();
        $vehicle = Vehicle::query()->create(['name' => 'Camion', 'plate' => 'VL001AA', 'current_km' => 0, 'maintenance_km' => 0]);
        $date = now()->startOfMonth()->addDays(2);

        $trip1 = Trip::query()->create([
            'user_id' => $driver->id,
            'filiale_id' => $filiale->id,
            'vehicle_id' => $vehicle->id,
            'date' => $date,
            'trip_order' => 1,
            'delivery_note_number' => '101',
            'price' => 5,
            'owner_price' => 10,
        ]);

        $trip2 = Trip::query()->create([
            'user_id' => $driver->id,
            'filiale_id' => $filiale->id,
            'vehicle_id' => $vehicle->id,
            'date' => $date->copy()->addHour(),
            'trip_order' => 2,
            'delivery_note_number' => '102',
            'price' => 20,
            'owner_price' => 30,
        ]);

        $reviewer = User::factory()->create(['role' => 'worker', 'is_approved' => true, 'panel_modules' => [User::PANEL_MODULE_BORDERO]]);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($reviewer);

        Livewire::test(TripScheduleEditor::class, ['userId' => $driver->id])
            ->call('moveTripEarlier', $trip2->id);

        $trip1->refresh();
        $trip2->refresh();

        $this->assertSame(2, $trip1->trip_order);
        $this->assertSame(1, $trip2->trip_order);
        $this->assertSame('20.00', $trip1->price);
        $this->assertSame('5.00', $trip2->price);
    }
}
