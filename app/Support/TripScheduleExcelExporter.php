<?php

namespace App\Support;

use App\Models\Trip;
use App\Models\User;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Esporta la "Scheda viaggi" di un autista in Excel con lo stesso identico
 * layout mostrato a schermo: una riga per giorno, colonne a gruppi di 3
 * per ogni viaggio (destinazione, bolla, prezzo), totale giorno in fondo
 * riga e totale mese/piattaforma in coda al foglio.
 */
class TripScheduleExcelExporter
{
    /**
     * @param  array<int, array{day: int, date: \Carbon\Carbon, trips: Collection<int, Trip>, total: float}>  $days
     * @param  Collection<int, array{platform: string, total: float}>  $platformTotals
     */
    public static function build(
        User $driver,
        string $monthLabel,
        array $days,
        int $maxTripsPerDay,
        Collection $platformTotals,
        int $totalTrips,
    ): Spreadsheet {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle(substr($monthLabel, 0, 31) ?: 'Scheda viaggi');

        $sheet->setCellValue('A1', $driver->full_name ?: 'Autista non indicato');
        $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $sheet->setCellValue('A2', $monthLabel);
        $sheet->getStyle('A2')->getFont()->setBold(true)->setSize(12);

        $headerRow = 4;
        $sheet->setCellValue('A' . $headerRow, 'Giorno');

        $column = 'B';

        for ($i = 1; $i <= $maxTripsPerDay; $i++) {
            $sheet->setCellValue($column . $headerRow, $i . '° viaggio');
            $sheet->mergeCells($column . $headerRow . ':' . self::nextColumn($column, 2) . $headerRow);
            $column = self::nextColumn($column, 3);
        }

        $sheet->setCellValue($column . $headerRow, 'Totale giorno');
        $lastColumn = $column;

        $sheet->getStyle('A' . $headerRow . ':' . $lastColumn . $headerRow)->getFont()->setBold(true);

        $row = $headerRow + 1;
        $monthTotal = 0.0;

        foreach ($days as $dayRow) {
            $sheet->setCellValue('A' . $row, $dayRow['day'] . ' - ' . $dayRow['date']->translatedFormat('D'));

            $column = 'B';
            $trips = $dayRow['trips'];

            for ($i = 0; $i < $maxTripsPerDay; $i++) {
                /** @var Trip|null $trip */
                $trip = $trips->get($i);

                if ($trip) {
                    $destCol = $column;
                    $bollaCol = self::nextColumn($column, 1);
                    $priceCol = self::nextColumn($column, 2);

                    $details = trim(
                        ($trip->vehicle?->plate ?? 'N/D')
                        . ($trip->platform ? ' · ' . $trip->platform->name : '')
                        . ' · ' . $trip->goods_type_label
                        . ' · ' . $trip->distance_label
                    );

                    $sheet->setCellValue($destCol . $row, ($trip->destinations_label ?: 'N/D') . "\n" . $details);
                    $sheet->getStyle($destCol . $row)->getAlignment()->setWrapText(true);

                    $sheet->setCellValue($bollaCol . $row, $trip->delivery_note_number);

                    $sheet->setCellValue($priceCol . $row, $trip->price !== null ? (float) $trip->price : null);
                    $sheet->getStyle($priceCol . $row)->getNumberFormat()->setFormatCode('#,##0.00 "€"');
                }

                $column = self::nextColumn($column, 3);
            }

            $sheet->setCellValue($column . $row, $dayRow['total'] > 0 ? (float) $dayRow['total'] : null);
            $sheet->getStyle($column . $row)->getNumberFormat()->setFormatCode('#,##0.00 "€"');
            $sheet->getStyle($column . $row)->getFont()->setBold(true);

            $monthTotal += (float) $dayRow['total'];
            $row++;
        }

        $row++;
        $sheet->setCellValue('A' . $row, 'Totale mese');
        $sheet->setCellValue('B' . $row, $monthTotal);
        $sheet->getStyle('A' . $row . ':B' . $row)->getFont()->setBold(true);
        $sheet->getStyle('B' . $row)->getNumberFormat()->setFormatCode('#,##0.00 "€"');
        $row++;

        $sheet->setCellValue('A' . $row, $totalTrips . ' viaggi nel mese');
        $row++;

        foreach ($platformTotals as $platformRow) {
            $row++;
            $sheet->setCellValue('A' . $row, $platformRow['platform']);
            $sheet->setCellValue('B' . $row, (float) $platformRow['total']);
            $sheet->getStyle('B' . $row)->getNumberFormat()->setFormatCode('#,##0.00 "€"');
        }

        $sheet->getColumnDimension('A')->setWidth(18);

        foreach (self::columnRange('B', $lastColumn) as $col) {
            $sheet->getColumnDimension($col)->setWidth(20);
        }

        return $spreadsheet;
    }

    public static function stream(Spreadsheet $spreadsheet, string $filename): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        return response()->streamDownload(function () use ($spreadsheet) {
            (new Xlsx($spreadsheet))->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    private static function nextColumn(string $column, int $offset): string
    {
        return \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex(
            \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($column) + $offset
        );
    }

    /**
     * @return array<int, string>
     */
    private static function columnRange(string $from, string $to): array
    {
        $fromIndex = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($from);
        $toIndex = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($to);

        $columns = [];

        for ($i = $fromIndex; $i <= $toIndex; $i++) {
            $columns[] = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i);
        }

        return $columns;
    }
}
