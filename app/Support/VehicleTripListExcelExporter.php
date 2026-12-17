<?php

namespace App\Support;

use App\Models\Trip;
use App\Models\Vehicle;
use Illuminate\Support\Collection;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class VehicleTripListExcelExporter
{
    private const HEADERS = [
        'N. Bolla', 'Data', 'Codice filiale', 'Scarichi', 'Guadagno (€)', 'Autista', 'Spiegazione prezzo',
    ];

    /**
     * Ogni viaggio su una riga principale, con eventuali extra (serale,
     * consegne multiple, ecc.) indicati su righe sotto, stessa logica
     * della lista autista: cosi' si vede sempre da cosa e' composto
     * il guadagno del veicolo, non solo il totale.
     *
     * @param  Collection<int, Trip>  $trips
     */
    public static function build(Vehicle $vehicle, Collection $trips): Spreadsheet
    {
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Lista viaggi');

        $sheet->setCellValue('B1', $vehicle->company ?: 'Societa\' non indicata');
        $sheet->getStyle('B1')->getFont()->setBold(true)->setSize(16);

        $sheet->setCellValue('B2', $vehicle->plate ?: 'N/D');
        $sheet->getStyle('B2')->getFont()->setBold(true)->setSize(12);

        $sheet->setCellValue('B4', 'LISTA VIAGGI');
        $sheet->getStyle('B4')->getFont()->setBold(true)->setSize(14);

        $headerRow = 6;
        $sheet->fromArray(self::HEADERS, null, 'B' . $headerRow);
        $sheet->getStyle('B' . $headerRow . ':H' . $headerRow)->getFont()->setBold(true);
        $sheet->getStyle('B' . $headerRow . ':H' . $headerRow)->getFill()
            ->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('D9E1F2');

        $row = $headerRow + 1;
        $grandTotal = 0.0;

        foreach ($trips as $trip) {
            $driverSurname = $trip->user?->surname ?? 'N/D';
            $ownerPrice = $trip->owner_price !== null ? (float) $trip->owner_price : null;

            $sheet->fromArray([
                $trip->delivery_note_number,
                $trip->date?->format('d/m'),
                $trip->filiale ? "{$trip->filiale->codice} - {$trip->filiale->name}" : 'N/D',
                $trip->scarichi,
                $ownerPrice,
                $driverSurname,
                $trip->ownerPriceExplanation() ?? '',
            ], null, 'B' . $row);

            $grandTotal += (float) ($ownerPrice ?? 0);
            $row++;

            foreach ($trip->extrasBreakdown() as $extra) {
                if ($extra['label'] === 'Prezzo base' || $extra['label'] === 'Supplemento scarichi') {
                    continue;
                }

                $sheet->setCellValue('D' . $row, $extra['label']);
                $sheet->setCellValue('F' . $row, (float) $extra['amount']);
                $row++;
            }

            if ((int) $trip->scarichi > 1) {
                $dischargeBonus = $trip->filiale?->goodsType?->dischargeBonusForScarichi((int) $trip->scarichi);

                if ($dischargeBonus !== null && $dischargeBonus > 0) {
                    $sheet->setCellValue('D' . $row, $trip->scarichi . ' Consegne');
                    $sheet->setCellValue('F' . $row, $dischargeBonus);
                    $row++;
                }
            }
        }

        $totalRow = $row;
        $sheet->setCellValue('E' . $totalRow, 'Totale');
        $sheet->setCellValue('F' . $totalRow, $grandTotal);
        $sheet->getStyle('E' . $totalRow . ':F' . $totalRow)->getFont()->setBold(true);

        foreach (range('B', 'H') as $column) {
            $sheet->getColumnDimension($column)->setAutoSize(true);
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
}
