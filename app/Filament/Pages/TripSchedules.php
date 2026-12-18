<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\ChecksPanelModules;
use App\Models\User;
use App\Support\BuildsMonthlyTripSchedule;
use App\Support\DriverTripsZipExporter;
use App\Support\TripScheduleExcelExporter;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;
use Livewire\WithPagination;

class TripSchedules extends Page
{
    use BuildsMonthlyTripSchedule;
    use ChecksPanelModules;
    use WithPagination;

    protected static ?string $navigationIcon = 'heroicon-o-calendar-days';
    protected static ?string $navigationLabel = 'Scheda viaggi';
    protected static ?string $title = 'Scheda viaggi';
    protected static ?string $navigationGroup = 'Movimenti';
    protected static string $view = 'filament.pages.trip-schedules';
    protected string $paginationTheme = 'tailwind';

    #[Url]
    public string $search = '';

    #[Url]
    public string $exportMonth = '';

    public int $perPage = 10;

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingPerPage(): void
    {
        $this->resetPage();
    }

    public static function canAccess(): bool
    {
        return static::currentUserCanAccessModules([User::PANEL_MODULE_TRIPS]);
    }

    public function markReviewed(int $userId): void
    {
        $actor = Auth::user();

        if (! $actor instanceof User || ! $actor->isAdmin()) {
            abort(403);
        }

        User::query()->whereKey($userId)->update(['trip_schedule_reviewed_at' => now()]);

        Notification::make()
            ->title('Autista visualizzato')
            ->success()
            ->send();
    }

    public function exportDriver(int $userId)
    {
        $driver = User::query()->findOrFail($userId);
        $month = $this->exportMonth ?: null;

        if ($month !== null) {
            $schedule = $this->buildMonthlyScheduleFor($driver, $month);

            $spreadsheet = TripScheduleExcelExporter::build(
                $driver,
                self::monthLabel($month),
                $schedule['days'],
                $schedule['maxTripsPerDay'],
                $schedule['platformTotals'],
                $schedule['totalTrips'],
            );

            return TripScheduleExcelExporter::stream(
                $spreadsheet,
                'viaggi-' . str($driver->full_name ?: 'autista')->slug() . '-' . $month . '.xlsx'
            );
        }

        $zip = DriverTripsZipExporter::buildForDriver($driver);

        return response()->streamDownload(function () use ($zip) {
            echo $zip;
        }, 'viaggi-' . str($driver->full_name ?: 'autista')->slug() . '.zip', [
            'Content-Type' => 'application/zip',
        ]);
    }

    public function exportAll()
    {
        $month = $this->exportMonth ?: null;

        $zip = DriverTripsZipExporter::buildForAllDrivers($month);

        $filename = $month
            ? 'viaggi-tutti-autisti-' . $month . '.zip'
            : 'viaggi-tutti-autisti.zip';

        return response()->streamDownload(function () use ($zip) {
            echo $zip;
        }, $filename, [
            'Content-Type' => 'application/zip',
        ]);
    }

    private static function monthLabel(string $month): string
    {
        $date = \Carbon\Carbon::createFromFormat('Y-m-d', $month . '-01');

        return ucfirst($date->translatedFormat('F Y'));
    }

    /**
     * @return LengthAwarePaginator<int, User>
     */
    public function getUsersProperty(): LengthAwarePaginator
    {
        return User::query()
            ->withCount('trips')
            ->withMax('trips as latest_trip_at', 'created_at')
            ->when($this->search !== '', function ($query) {
                $term = '%' . $this->search . '%';
                $query->where(fn ($q) => $q
                    ->where('name', 'like', $term)
                    ->orWhere('surname', 'like', $term));
            })
            ->orderByDesc('trips_count')
            ->orderBy('name')
            ->paginate($this->perPage);
    }
}
