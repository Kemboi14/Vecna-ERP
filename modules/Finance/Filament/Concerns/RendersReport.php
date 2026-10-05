<?php

namespace Modules\Finance\Filament\Concerns;

use Barryvdh\DomPDF\Facade\Pdf;
use Filament\Actions\Action;
use Filament\Forms\Form;
use Illuminate\Support\Carbon;
use Modules\Core\Services\Settings;
use Modules\Finance\Support\Csv;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Shared behaviour of accounting report screens: a live filter form, an on-screen table,
 * CSV export and a print-friendly PDF (dompdf), all from one normalised report array:
 *
 *   ['title' => ..., 'subtitle' => ..., 'filename' => 'trial-balance-2026-09-30',
 *    'columns' => [['label' => 'Debit', 'align' => 'right', 'money' => true], ...],
 *    'rows' => [['type' => 'heading|row|subtotal|total|note', 'cells' => [...], 'url' => ?string], ...],
 *    'summary' => [['label' => ..., 'value' => ..., 'money' => bool]], 'warnings' => [...],
 *    'status' => ['ok' => bool, 'message' => string] | null]
 */
trait RendersReport
{
    public ?array $filters = [];

    /** @return array<int, \Filament\Forms\Components\Component> */
    abstract protected function filterSchema(): array;

    /** @return array<string, mixed> */
    abstract protected function defaultFilters(): array;

    /** @return array<string, mixed> */
    abstract public function report(): array;

    public function mount(): void
    {
        $this->form->fill($this->defaultFilters());
    }

    public function form(Form $form): Form
    {
        return $form->schema($this->filterSchema())->statePath('filters')->columns(4);
    }

    protected function filter(string $key, mixed $default = null): mixed
    {
        return $this->filters[$key] ?? $default;
    }

    protected function dateFilter(string $key, ?string $default = null): string
    {
        $value = $this->filters[$key] ?? null;

        return $value ? Carbon::parse($value)->toDateString() : ($default ?? today()->toDateString());
    }

    protected function getHeaderActions(): array
    {
        return array_merge($this->extraHeaderActions(), [
            Action::make('exportCsv')
                ->label('CSV')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->action(fn () => $this->exportCsv()),
            Action::make('exportPdf')
                ->label('PDF')
                ->icon('heroicon-o-printer')
                ->color('gray')
                ->action(fn () => $this->exportPdf()),
        ]);
    }

    /** @return array<int, Action> */
    protected function extraHeaderActions(): array
    {
        return [];
    }

    public function exportCsv(): StreamedResponse
    {
        $report = $this->report();
        $headers = array_map(fn ($c) => $c['label'], $report['columns']);
        $rows = [];

        foreach ($report['rows'] as $row) {
            $cells = [];

            foreach ($report['columns'] as $i => $column) {
                $value = $row['cells'][$i] ?? null;
                $cells[] = ($column['money'] ?? false) && is_numeric($value) ? Csv::amount($value) : $value;
            }

            $rows[] = $cells;
        }

        return Csv::download(($report['filename'] ?? 'report') . '.csv', $headers, $rows);
    }

    public function exportPdf(): StreamedResponse
    {
        $report = $this->report();
        $settings = app(Settings::class);

        $pdf = Pdf::loadView('finance::pdf.report', [
            'report' => $report,
            'company' => $settings->companyName(),
            'kraPin' => $settings->get('company.kra_pin'),
            'generatedAt' => now()->format('d M Y H:i'),
            'generatedBy' => auth()->user()?->name,
        ])->setPaper('a4', count($report['columns']) > 6 ? 'landscape' : 'portrait');

        $output = $pdf->output();

        return response()->streamDownload(fn () => print($output), ($report['filename'] ?? 'report') . '.pdf', ['Content-Type' => 'application/pdf']);
    }

    protected function getViewData(): array
    {
        return ['report' => $this->report()];
    }
}
