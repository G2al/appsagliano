<?php

namespace App\Support;

use App\Models\Trip;
use App\Models\User;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class DriverTripListExcelExporter
{
    /**
     * Colonne di ogni "blocco viaggio", stessa logica della Scheda bordero
     * a schermo: un blocco per ogni viaggio del giorno, affiancati in
     * orizzontale invece che un elenco con una riga per viaggio.
     */
    private const BLOCK_HEADERS = ['N. Bordero', 'Filiale', 'Guadagno (€)', 'Targa'];

    /**
     * @param  Collection<int, Trip>  $trips
     */
    public static function build(User $driver, int $listNumber, Collection $trips): Spreadsheet
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Lista ' . $listNumber);

        $sheet->setCellValue('B1', $driver->company ?: 'Societa\' non indicata');
        $sheet->getStyle('B1')->getFont()->setBold(true)->setSize(16);

        $sheet->setCellValue('B2', $driver->full_name);
        $sheet->getStyle('B2')->getFont()->setBold(true)->setSize(12);

        $sheet->setCellValue('B4', 'LISTA ' . $listNumber);
        $sheet->getStyle('B4')->getFont()->setBold(true)->setSize(14);

        $byDay = $trips->groupBy(fn (Trip $trip) => $trip->date->toDateString())->sortKeys();
        $maxPerDay = max(1, (int) $byDay->map->count()->max());

        $blockWidth = count(self::BLOCK_HEADERS);
        $firstBlockColumnIndex = 3; // colonna C: la B e' il "Giorno"

        $groupHeaderRow = 6;
        $columnsHeaderRow = 7;

        $sheet->setCellValue('B' . $groupHeaderRow, 'Giorno');
        $sheet->mergeCells('B' . $groupHeaderRow . ':B' . $columnsHeaderRow);
        $sheet->getStyle('B' . $groupHeaderRow)->getFont()->setBold(true);

        for ($slot = 0; $slot < $maxPerDay; $slot++) {
            $startCol = $firstBlockColumnIndex + ($slot * $blockWidth);
            $endCol = $startCol + $blockWidth - 1;
            $startLetter = self::columnLetter($startCol);
            $endLetter = self::columnLetter($endCol);

            $sheet->setCellValue($startLetter . $groupHeaderRow, 'Viaggio ' . ($slot + 1));
            $sheet->mergeCells($startLetter . $groupHeaderRow . ':' . $endLetter . $groupHeaderRow);
            $sheet->getStyle($startLetter . $groupHeaderRow)->getFont()->setBold(true);
            $sheet->getStyle($startLetter . $groupHeaderRow . ':' . $endLetter . $groupHeaderRow)->getFill()
                ->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('D9E1F2');

            $sheet->fromArray(self::BLOCK_HEADERS, null, $startLetter . $columnsHeaderRow);
            $sheet->getStyle($startLetter . $columnsHeaderRow . ':' . $endLetter . $columnsHeaderRow)->getFont()->setBold(true);
        }

        $row = $columnsHeaderRow + 1;
        $grandTotal = 0.0;

        foreach ($byDay as $dateString => $dayTrips) {
            $sheet->setCellValue('B' . $row, \Illuminate\Support\Carbon::parse($dateString)->format('d/m'));

            foreach ($dayTrips->values() as $slot => $trip) {
                $startCol = $firstBlockColumnIndex + ($slot * $blockWidth);
                $startLetter = self::columnLetter($startCol);

                $sheet->fromArray([
                    $trip->delivery_note_number,
                    $trip->filiale ? "{$trip->filiale->codice} - {$trip->filiale->name}" : 'N/D',
                    $trip->owner_price !== null ? (float) $trip->owner_price : null,
                    $trip->vehicle?->plate ?? 'N/D',
                ], null, $startLetter . $row);

                $grandTotal += (float) ($trip->owner_price ?? 0);
            }

            $row++;
        }

        $totalRow = $row + 1;
        $sheet->setCellValue('B' . $totalRow, 'Totale');
        $sheet->setCellValue('C' . $totalRow, $grandTotal);
        $sheet->getStyle('B' . $totalRow . ':C' . $totalRow)->getFont()->setBold(true);

        $lastColumn = self::columnLetter($firstBlockColumnIndex + ($maxPerDay * $blockWidth) - 1);

        foreach (self::columnRange('B', $lastColumn) as $column) {
            $sheet->getColumnDimension($column)->setAutoSize(true);
        }

        $sheet->getStyle('B1:B4')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);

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

    private static function columnLetter(int $index): string
    {
        return \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($index);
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
            $columns[] = self::columnLetter($i);
        }

        return $columns;
    }
}
