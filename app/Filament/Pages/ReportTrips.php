<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\TripsByDriverTable;
use App\Filament\Widgets\TripsByFilialeDriverTable;
use App\Filament\Widgets\TripsByGoodsTypeTable;
use App\Filament\Widgets\TripsByPlatformGoodsTypeTable;
use App\Filament\Widgets\TripsByPlatformTable;
use App\Filament\Widgets\TripsByVehicleDriverTable;
use App\Filament\Widgets\TripsByVehicleTable;
use App\Filament\Widgets\TripsListTable;
use App\Filament\Widgets\TripsStats;
use App\Models\User;
use Carbon\Carbon;
use Filament\Forms\Components\DatePicker;
use Filament\Pages\Dashboard\Actions\FilterAction;
use Filament\Pages\Dashboard\Concerns\HasFiltersAction;
use Filament\Pages\Page;

class ReportTrips extends Page
{
    use HasFiltersAction;

    protected static ?string $navigationIcon = 'heroicon-o-chart-bar';
    protected static ?string $navigationLabel = 'Report bordero';
    protected static ?string $title = 'Report bordero';
    protected static ?string $navigationGroup = 'Report';
    protected static string $view = 'filament.pages.report-trips';
    protected static bool $shouldRegisterNavigation = true;

    protected function getHeaderActions(): array
    {
        return [
            FilterAction::make()
                ->form([
                    DatePicker::make('start_date')
                        ->label('Dal')
                        ->default(now()->subMonthNoOverflow()->startOfMonth())
                        ->required(),
                    DatePicker::make('end_date')
                        ->label('Al')
                        ->default(now()->subMonthNoOverflow()->endOfMonth())
                        ->required(),
                ]),
            \Filament\Actions\Action::make('previous_month')
                ->label('Mese precedente')
                ->icon('heroicon-o-calendar')
                ->action(function () {
                    $this->filters = [
                        'start_date' => now()->subMonthNoOverflow()->startOfMonth()->toDateString(),
                        'end_date' => now()->subMonthNoOverflow()->endOfMonth()->toDateString(),
                    ];
                }),
        ];
    }

    public function getSubheading(): string
    {
        $startRaw = $this->filters['start_date'] ?? null;
        $endRaw = $this->filters['end_date'] ?? null;

        $start = Carbon::parse($startRaw ?: now()->startOfMonth());
        $end = Carbon::parse($endRaw ?: now());

        return 'Periodo filtrato: dal ' . $start->translatedFormat('d F Y') . ' al ' . $end->translatedFormat('d F Y');
    }

    public function getWidgetData(): array
    {
        return [
            'filters' => $this->filters,
        ];
    }

    protected function getHeaderWidgets(): array
    {
        return [
            TripsStats::class,
            TripsByGoodsTypeTable::class,
            TripsByPlatformTable::class,
            TripsByPlatformGoodsTypeTable::class,
            TripsByVehicleTable::class,
            TripsByDriverTable::class,
            TripsByFilialeDriverTable::class,
            TripsByVehicleDriverTable::class,
        ];
    }

    protected function getFooterWidgets(): array
    {
        return [
            TripsListTable::class,
        ];
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            return false;
        }

        return $user->isAdmin() || $user->canAccessBorderoArea();
    }
}
