<?php

namespace App\Support;

use App\Models\Trip;
use App\Models\User;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use ZipArchive;

class DriverTripsZipExporter
{
    use BuildsMonthlyTripSchedule;

    private const MONTH_NAMES = [
        1 => '01-Gennaio', 2 => '02-Febbraio', 3 => '03-Marzo', 4 => '04-Aprile',
        5 => '05-Maggio', 6 => '06-Giugno', 7 => '07-Luglio', 8 => '08-Agosto',
        9 => '09-Settembre', 10 => '10-Ottobre', 11 => '11-Novembre', 12 => '12-Dicembre',
    ];

    /**
     * Esporta i viaggi di un singolo autista. Se $month e' indicato
     * (formato Y-m), esporta un unico .xlsx con solo quel mese; altrimenti
     * esporta uno zip con un file .xlsx per ogni mese che ha viaggi.
     */
    public static function buildForDriver(User $driver, ?string $month = null): string
    {
        $trips = Trip::query()
            ->with(['vehicle', 'platform', 'attachments'])
            ->where('user_id', $driver->id)
            ->orderBy('date')
            ->get();

        return self::buildZip([$driver->id => $driver], $trips, $month);
    }

    /**
     * Esporta i viaggi di TUTTI gli autisti, stessa struttura a cartelle,
     * una sottocartella per autista dentro ogni mese. Se $month e'
     * indicato (formato Y-m), include solo quel mese.
     */
    public static function buildForAllDrivers(?string $month = null): string
    {
        $drivers = User::query()->where('role', 'worker')->get()->keyBy('id');

        $trips = Trip::query()
            ->with(['vehicle', 'platform', 'attachments', 'user'])
            ->whereIn('user_id', $drivers->keys())
            ->orderBy('date')
            ->get();

        return self::buildZip($drivers->all(), $trips, $month);
    }

    /**
     * @param  array<int, User>  $drivers
     * @param  Collection<int, Trip>  $trips
     */
    private static function buildZip(array $drivers, Collection $trips, ?string $month = null): string
    {
        $tmpPath = tempnam(sys_get_temp_dir(), 'trips_export_') . '.zip';

        $zip = new ZipArchive();
        $zip->open($tmpPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);

        if ($month !== null) {
            $trips = $trips->filter(fn (Trip $trip) => $trip->date->format('Y-m') === $month)->values();
        }

        $grouped = $trips->groupBy(fn (Trip $trip) => $trip->user_id . '|' . $trip->date->format('Y-m'));

        $tmpXlsxFiles = [];
        $exporter = new self();

        foreach ($grouped as $key => $monthlyTrips) {
            [$userId, $yearMonth] = explode('|', $key);
            $driver = $drivers[(int) $userId] ?? null;

            if (! $driver) {
                continue;
            }

            [$year, $monthNumber] = explode('-', $yearMonth);
            $monthLabel = self::MONTH_NAMES[(int) $monthNumber] ?? $monthNumber;
            $driverFolder = self::sanitize($driver->full_name ?: ('autista-' . $driver->id));

            $schedule = $exporter->buildMonthlyScheduleFor($driver, $yearMonth);

            $spreadsheet = TripScheduleExcelExporter::build(
                $driver,
                $monthLabel . ' ' . $year,
                $schedule['days'],
                $schedule['maxTripsPerDay'],
                $schedule['platformTotals'],
                $schedule['totalTrips'],
            );

            $tmpXlsx = tempnam(sys_get_temp_dir(), 'trip_month_') . '.xlsx';
            (new Xlsx($spreadsheet))->save($tmpXlsx);
            $tmpXlsxFiles[] = $tmpXlsx;

            $zip->addFile($tmpXlsx, "{$year}/{$monthLabel}/{$driverFolder}/{$monthLabel}-{$year}.xlsx");
        }

        $zip->close();

        foreach ($tmpXlsxFiles as $tmpXlsx) {
            @unlink($tmpXlsx);
        }

        $content = file_get_contents($tmpPath);
        unlink($tmpPath);

        return $content;
    }

    private static function sanitize(string $value): string
    {
        return trim(preg_replace('/[^A-Za-z0-9\- ]/', '', $value)) ?: 'autista';
    }
}
