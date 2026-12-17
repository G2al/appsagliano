<?php

namespace App\Support;

use App\Models\Trip;
use App\Models\User;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class DriverTripListExcelExporter
{
    private const VAT_PERCENTAGE = 22;

    /**
     * Elenco "piatto" (una riga per viaggio + righe sotto per gli extra),
     * come il file Excel storico gia' in uso dall'autista.
     *
     * @param  Collection<int, Trip>  $trips
     */
    public static function build(User $driver, int $listNumber, Collection $trips): Spreadsheet
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Lista ' . $listNumber);

        $sheet->setCellValue('D1', $driver->company ?: 'Societa\' non indicata');
        $sheet->getStyle('D1')->getFont()->setBold(true)->setSize(16);

        $sheet->setCellValue('D2', $driver->full_name);
        $sheet->getStyle('D2')->getFont()->setBold(true)->setSize(12);

        $sheet->setCellValue('D4', 'LISTA ' . $listNumber);
        $sheet->getStyle('D4')->getFont()->setBold(true)->setSize(14);

        $headerRow = 6;
        $sheet->fromArray(['N. Bolla', 'Data', 'Codice filiale', 'Prezzo (€)', 'Targa', 'N. Viaggio'], null, 'A' . $headerRow);
        $sheet->getStyle('A' . $headerRow . ':F' . $headerRow)->getFont()->setBold(true);

        $row = $headerRow + 1;
        $totaleImponibile = 0.0;
        $viaggiCount = 0;

        foreach ($trips->sortBy(fn (Trip $trip) => $trip->date->toDateString()) as $trip) {
            $plate = $trip->vehicle?->plate ?? 'N/D';
            $filialeLabel = $trip->filiale ? "{$trip->filiale->codice} - {$trip->filiale->name}" : 'N/D';
            $price = (float) ($trip->price ?? 0);

            $sheet->fromArray([
                $trip->delivery_note_number,
                $trip->date->format('d-M'),
                $filialeLabel,
                $price,
                $plate,
                $trip->trip_order,
            ], null, 'A' . $row);

            $totaleImponibile += $price;
            $viaggiCount++;
            $row++;

            foreach ($trip->extrasBreakdown() as $extra) {
                if ($extra['label'] === 'Prezzo base' || $extra['label'] === 'Supplemento scarichi') {
                    continue;
                }

                $sheet->setCellValue('C' . $row, $extra['label']);
                $sheet->setCellValue('D' . $row, (float) $extra['amount']);
                $sheet->setCellValue('E' . $row, $plate);
                $sheet->getStyle('D' . $row)->getNumberFormat()->setFormatCode('#,##0.00 "€"');

                $totaleImponibile += (float) $extra['amount'];
                $row++;
            }

            if ((int) $trip->scarichi > 1) {
                $dischargeBonus = $trip->filiale?->goodsType?->dischargeBonusForScarichi((int) $trip->scarichi);

                if ($dischargeBonus !== null && $dischargeBonus > 0) {
                    $sheet->setCellValue('C' . $row, $trip->scarichi . ' Consegne');
                    $sheet->setCellValue('D' . $row, $dischargeBonus);
                    $sheet->setCellValue('E' . $row, $plate);
                    $sheet->getStyle('D' . $row)->getNumberFormat()->setFormatCode('#,##0.00 "€"');

                    $totaleImponibile += $dischargeBonus;
                    $row++;
                }
            }
        }

        $sheet->getStyle('D' . ($headerRow + 1) . ':D' . ($row - 1))->getNumberFormat()->setFormatCode('#,##0.00 "€"');

        $row++;
        $iva = round($totaleImponibile * self::VAT_PERCENTAGE / 100, 2);
        $totale = $totaleImponibile + $iva;

        $sheet->setCellValue('C' . $row, 'Totale Imponibile');
        $sheet->setCellValue('D' . $row, $totaleImponibile);
        $sheet->setCellValue('G' . $row, $viaggiCount);
        $sheet->getStyle('C' . $row . ':D' . $row)->getFont()->setBold(true);
        $row++;

        $sheet->setCellValue('C' . $row, 'Iva');
        $sheet->setCellValue('D' . $row, $iva);
        $sheet->getStyle('C' . $row . ':D' . $row)->getFont()->setBold(true);
        $row++;

        $sheet->setCellValue('C' . $row, 'Totale');
        $sheet->setCellValue('D' . $row, $totale);
        $sheet->getStyle('C' . $row . ':D' . $row)->getFont()->setBold(true);

        $sheet->getStyle('D' . ($row - 2) . ':D' . $row)->getNumberFormat()->setFormatCode('#,##0.00 "€"');

        foreach (['A', 'B', 'C', 'D', 'E', 'F'] as $column) {
            $sheet->getColumnDimension($column)->setAutoSize(true);
        }

        $sheet->getStyle('D1:D4')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);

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
}
