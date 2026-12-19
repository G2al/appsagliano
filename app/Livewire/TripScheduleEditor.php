<?php

namespace App\Livewire;

use App\Filament\Concerns\ChecksPanelModules;
use App\Models\Platform;
use App\Models\PlatformAddress;
use App\Models\Trip;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\TripDistanceCalculator;
use App\Support\BuildsMonthlyTripSchedule;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Component;

class TripScheduleEditor extends Component implements HasActions, HasForms
{
    use BuildsMonthlyTripSchedule;
    use ChecksPanelModules;
    use InteractsWithActions;
    use InteractsWithForms;

    public int $userId;

    public string $month;

    /** @var array<int, string> */
    public array $prices = [];

    public function mount(int $userId): void
    {
        $this->userId = $userId;
        $this->month = now()->format('Y-m');
    }

    public function updatePrice(int $tripId): void
    {
        if (! static::currentUserCanAccessModules([User::PANEL_MODULE_TRIPS])) {
            abort(403);
        }

        $trip = Trip::query()
            ->where('user_id', $this->userId)
            ->findOrFail($tripId);

        $raw = str_replace(',', '.', trim((string) ($this->prices[$tripId] ?? '')));

        $trip->price = $raw === '' ? null : round((float) $raw, 2);
        $trip->save();

        $this->prices[$tripId] = $trip->price !== null
            ? number_format((float) $trip->price, 2, '.', '')
            : '';

        Notification::make()
            ->title('Importo aggiornato')
            ->success()
            ->send();

        $this->dispatch('price-saved', tripId: $tripId);
    }

    /**
     * Permette all'admin di aprire e modificare liberamente un viaggio
     * direttamente dalla Scheda viaggi, senza entrare nella sezione Viaggi.
     */
    public function editTripAction(): Action
    {
        return Action::make('editTrip')
            ->label('Modifica viaggio')
            ->modalHeading('Modifica viaggio')
            ->modalWidth('2xl')
            ->form([
                Forms\Components\Select::make('user_id')
                    ->label('Autista')
                    ->options(fn () => User::query()->orderBy('name')->get()->mapWithKeys(fn (User $u) => [$u->id => $u->full_name])->toArray())
                    ->searchable()
                    ->required(),
                Forms\Components\DateTimePicker::make('date')
                    ->label('Data e ora')
                    ->seconds(false)
                    ->required(),
                Forms\Components\Select::make('platform_id')
                    ->label('Piattaforma')
                    ->options(fn () => Platform::query()->orderBy('name')->pluck('name', 'id')->toArray())
                    ->searchable()
                    ->live()
                    ->afterStateUpdated(fn (Forms\Set $set) => $set('platform_address_id', null))
                    ->required(),
                Forms\Components\Select::make('platform_address_id')
                    ->label('Indirizzo piattaforma')
                    ->options(fn (Forms\Get $get) => $get('platform_id')
                        ? PlatformAddress::query()->where('platform_id', $get('platform_id'))->pluck('address', 'id')
                        : [])
                    ->visible(fn (Forms\Get $get) => $get('platform_id')
                        && PlatformAddress::query()->where('platform_id', $get('platform_id'))->count() > 1)
                    ->required(fn (Forms\Get $get) => $get('platform_id')
                        && PlatformAddress::query()->where('platform_id', $get('platform_id'))->count() > 1)
                    ->live(),
                Forms\Components\Select::make('vehicle_id')
                    ->label('Veicolo')
                    ->options(fn () => Vehicle::query()
                        ->orderBy('plate')
                        ->get()
                        ->mapWithKeys(fn (Vehicle $v) => [$v->id => trim(($v->plate ? $v->plate . ' - ' : '') . ($v->name ?? ''))])
                        ->toArray())
                    ->searchable()
                    ->required(),
                Forms\Components\Repeater::make('destinations')
                    ->label('Destinazioni')
                    ->simple(
                        Forms\Components\TextInput::make('destination')
                            ->label('Destinazione')
                            ->required()
                            ->maxLength(255)
                    )
                    ->addActionLabel('Aggiungi destinazione')
                    ->minItems(1)
                    ->defaultItems(1)
                    ->required(),
                Forms\Components\Radio::make('goods_type')
                    ->label('Dicitura')
                    ->options(Trip::goodsTypeOptions())
                    ->inline()
                    ->required(),
                Forms\Components\TextInput::make('delivery_note_number')
                    ->label('Bolla')
                    ->regex('/^[0-9-]+$/')
                    ->validationMessages(['regex' => 'La bolla puo contenere solo numeri e trattini.'])
                    ->maxLength(30)
                    ->required(),
                Forms\Components\TextInput::make('price')
                    ->label('Prezzo viaggio (€)')
                    ->numeric()
                    ->step('0.01')
                    ->minValue(0)
                    ->nullable()
                    ->helperText('Inserendo il prezzo il viaggio risulta certificato.'),
                Forms\Components\FileUpload::make('attachments')
                    ->label('Allegati')
                    ->multiple()
                    ->reorderable()
                    ->appendFiles()
                    ->acceptedFileTypes(['image/*', 'application/pdf'])
                    ->directory('trips')
                    ->disk('public')
                    ->visibility('public')
                    ->downloadable()
                    ->openable()
                    ->previewable(),
            ])
            ->fillForm(function (array $arguments): array {
                $trip = Trip::with('attachments')->findOrFail($arguments['trip']);

                return [
                    ...$trip->only(['user_id', 'date', 'platform_id', 'platform_address_id', 'vehicle_id', 'destinations', 'goods_type', 'delivery_note_number', 'price']),
                    'attachments' => $trip->attachments->pluck('path')->toArray(),
                ];
            })
            ->action(function (array $data, array $arguments): void {
                if (! auth()->user()?->isAdmin()) {
                    abort(403);
                }

                $trip = Trip::findOrFail($arguments['trip']);
                $keptPaths = $data['attachments'] ?? [];
                unset($data['attachments']);

                $trip->fill($data);
                $distanceRelevantChanged = $trip->isDirty(['platform_id', 'platform_address_id', 'destinations']);
                $trip->save();

                $existing = $trip->attachments()->get();

                foreach ($existing as $attachment) {
                    if (! in_array($attachment->path, $keptPaths, true)) {
                        Storage::disk('public')->delete($attachment->path);
                        $attachment->delete();
                    }
                }

                $existingPaths = $existing->pluck('path')->all();

                foreach ($keptPaths as $path) {
                    if (! in_array($path, $existingPaths, true)) {
                        $trip->attachments()->create(['path' => $path]);
                    }
                }

                if ($distanceRelevantChanged) {
                    app(TripDistanceCalculator::class)->calculate($trip);
                }

                Notification::make()
                    ->title('Viaggio aggiornato')
                    ->success()
                    ->send();
            })
            ->visible(fn () => auth()->user()?->isAdmin());
    }

    public function render()
    {
        $owner = User::findOrFail($this->userId);
        $schedule = $this->buildMonthlyScheduleFor($owner, $this->month);

        foreach ($schedule['days'] as $day) {
            foreach ($day['trips'] as $trip) {
                if (! array_key_exists($trip->id, $this->prices)) {
                    $this->prices[$trip->id] = $trip->price !== null
                        ? number_format((float) $trip->price, 2, '.', '')
                        : '';
                }
            }
        }

        return view('livewire.trip-schedule-editor', [
            'owner' => $owner,
            ...$schedule,
        ]);
    }
}
