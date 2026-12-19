<?php

namespace App\Filament\Widgets;

use App\Filament\Widgets\Concerns\InteractsWithReportTableChecks;
use App\Filament\Widgets\Concerns\RendersAttachmentLightbox;
use App\Models\Maintenance;
use App\Models\Trip;
use App\Support\GenericExcelExporter;
use Carbon\Carbon;
use Filament\Tables;
use Filament\Widgets\Concerns\InteractsWithPageFilters;
use Filament\Widgets\TableWidget as BaseWidget;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\HtmlString;

/**
 * Le manutenzioni non hanno una piattaforma propria (sono legate solo a
 * veicolo e fornitore): la spesa viene quindi attribuita a ogni piattaforma
 * per cui il veicolo ha effettuato viaggi nel periodo. Se un veicolo lavora
 * per piu' piattaforme, la sua spesa di manutenzione compare su ciascuna:
 * e' una stima di attribuzione, non una suddivisione esatta.
 */
class MaintenancesByPlatformTable extends BaseWidget
{
    use InteractsWithPageFilters;
    use InteractsWithReportTableChecks;
    use RendersAttachmentLightbox;

    protected int|string|array $columnSpan = 'full';
    protected static ?string $heading = 'Manutenzioni per piattaforma (stima)';

    protected function getTableQuery(): Builder
    {
        [$start, $end] = $this->resolveDateRange();

        return Maintenance::query()
            ->selectRaw("
                MIN(maintenances.id) as id,
                vehicle_platforms.platform_id as platform_id,
                platforms.name,
                SUM(maintenances.price) as price_total,
                ROUND(SUM(maintenances.price * (1 + (COALESCE(maintenances.vat_percentage, 0) / 100))), 2) as price_total_with_vat,
                COUNT(*) as maintenances_count
            ")
            ->joinSub(
                Trip::query()
                    ->select('vehicle_id', 'platform_id')
                    ->whereBetween('date', [$start, $end])
                    ->distinct(),
                'vehicle_platforms',
                'vehicle_platforms.vehicle_id',
                '=',
                'maintenances.vehicle_id'
            )
            ->leftJoin('platforms', 'platforms.id', '=', 'vehicle_platforms.platform_id')
            ->whereBetween('maintenances.date', [$start, $end])
            ->groupBy('vehicle_platforms.platform_id', 'platforms.name');
    }

    protected function getTableColumns(): array
    {
        return [
            $this->getReportTableCheckColumn(),
            Tables\Columns\TextColumn::make('name')
                ->label('Piattaforma')
                ->placeholder('N/D')
                ->searchable(['platforms.name']),
            Tables\Columns\TextColumn::make('price_total')
                ->label('Spesa')
                ->money('EUR', true)
                ->sortable(),
            Tables\Columns\TextColumn::make('price_total_with_vat')
                ->label('Spesa (IVA)')
                ->money('EUR', true)
                ->sortable(),
            Tables\Columns\TextColumn::make('maintenances_count')
                ->label('Interventi')
                ->sortable(),
        ];
    }

    protected function getTableFilters(): array
    {
        return [
            $this->getReportTableCheckedFilter(),
        ];
    }

    protected function getReportTableRowKeySql(): string
    {
        return "CONCAT('platform:', COALESCE(vehicle_platforms.platform_id, 0))";
    }

    protected function getReportTableRowKey(Model $record): string
    {
        return 'platform:' . (int) $record->platform_id;
    }

    protected function getTableHeaderActions(): array
    {
        return [
            Tables\Actions\Action::make('export_excel')
                ->label('Esporta Excel')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->action(function () {
                    $rows = $this->getTableQuery()->get()->map(fn ($r) => [
                        $r->name,
                        (float) $r->price_total,
                        (float) $r->price_total_with_vat,
                        (int) $r->maintenances_count,
                    ]);

                    $spreadsheet = GenericExcelExporter::build('Manutenzioni per piattaforma', ['Piattaforma', 'Spesa (€)', 'Spesa IVA (€)', 'Interventi'], $rows);

                    return GenericExcelExporter::stream($spreadsheet, 'manutenzioni-per-piattaforma.xlsx');
                }),
        ];
    }

    protected function getTableActions(): array
    {
        return [
            Tables\Actions\Action::make('dettagli')
                ->label('Vedi interventi')
                ->icon('heroicon-o-list-bullet')
                ->modalHeading('Interventi della piattaforma')
                ->modalWidth('5xl')
                ->modalSubmitAction(false)
                ->modalCancelActionLabel('Chiudi')
                ->modalContent(fn ($record) => new HtmlString(
                    $this->renderDetailsForPlatform($record->platform_id !== null ? (int) $record->platform_id : null, $record->name ?? 'N/D')
                )),
        ];
    }

    private function renderDetailsForPlatform(?int $platformId, string $label): string
    {
        [$start, $end] = $this->resolveDateRange();

        $vehicleIds = Trip::query()
            ->whereBetween('date', [$start, $end])
            ->when(
                $platformId !== null,
                fn (Builder $query) => $query->where('platform_id', $platformId),
                fn (Builder $query) => $query->whereNull('platform_id')
            )
            ->distinct()
            ->pluck('vehicle_id');

        $rows = Maintenance::with(['vehicle', 'supplier'])
            ->whereIn('vehicle_id', $vehicleIds)
            ->whereBetween('date', [$start, $end])
            ->orderByDesc('date')
            ->limit(50)
            ->get()
            ->map(function (Maintenance $m) {
                $date = $m->date?->format('d/m/Y H:i') ?? 'N/D';
                $vehicle = trim(($m->vehicle?->plate ? $m->vehicle->plate . ' - ' : '') . ($m->vehicle?->name ?? 'Veicolo'));
                $supplier = $m->supplier?->name ?? 'N/D';
                $price = $m->price !== null ? '€ ' . number_format((float) $m->price, 2, ',', '.') : '€ 0,00';
                $note = $m->notes ?: '';
                $attachment = $m->attachment_url
                    ? $this->renderAttachmentLightbox($m->attachment_url)
                    : 'N/D';

                return "<tr>
                    <td class=\"px-2 py-1 whitespace-nowrap text-sm\">{$date}</td>
                    <td class=\"px-2 py-1 whitespace-nowrap text-sm\">{$vehicle}</td>
                    <td class=\"px-2 py-1 whitespace-nowrap text-sm\">" . e($supplier) . "</td>
                    <td class=\"px-2 py-1 whitespace-nowrap text-sm\">{$price}</td>
                    <td class=\"px-2 py-1 text-sm\">" . e($note) . "</td>
                    <td class=\"px-2 py-1 whitespace-nowrap text-sm\">{$attachment}</td>
                </tr>";
            })->implode('');

        if ($rows === '') {
            $rows = '<tr><td colspan="6" class="px-2 py-3 text-sm text-center text-gray-500">Nessun intervento</td></tr>';
        }

        return <<<HTML
            <div class="space-y-2">
                <div class="text-sm font-semibold">Piattaforma: {$label}</div>
                <div class="text-xs text-gray-500">Interventi dei veicoli che hanno fatto almeno un viaggio per questa piattaforma nel periodo.</div>
                <div class="overflow-x-auto rounded-lg border border-gray-200 dark:border-gray-700">
                    <table class="min-w-full text-left text-sm">
                        <thead class="bg-gray-50 dark:bg-gray-800">
                            <tr>
                                <th class="px-2 py-2 font-medium">Data</th>
                                <th class="px-2 py-2 font-medium">Veicolo</th>
                                <th class="px-2 py-2 font-medium">Fornitore</th>
                                <th class="px-2 py-2 font-medium">Prezzo</th>
                                <th class="px-2 py-2 font-medium">Note</th>
                                <th class="px-2 py-2 font-medium">Allegato</th>
                            </tr>
                        </thead>
                        <tbody>
                            {$rows}
                        </tbody>
                    </table>
                </div>
            </div>
        HTML;
    }

    private function resolveDateRange(): array
    {
        $filters = $this->filters ?? [];
        $startRaw = $filters['start_date'] ?? null;
        $endRaw = $filters['end_date'] ?? null;

        $start = Carbon::parse($startRaw ?: now()->startOfMonth())->startOfDay();
        $end = Carbon::parse($endRaw ?: now())->endOfDay();

        return [$start, $end];
    }
}
