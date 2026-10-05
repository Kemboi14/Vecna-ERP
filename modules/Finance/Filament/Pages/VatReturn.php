<?php

namespace Modules\Finance\Filament\Pages;

use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Carbon;
use Modules\Core\Filament\Concerns\ChecksPageAccess;
use Modules\Finance\Exceptions\AccountingException;
use Modules\Finance\Filament\Concerns\RendersReport;
use Modules\Finance\Services\KraVatReportingService;
use Modules\Finance\Support\Csv;

/**
 * Monthly KRA VAT3 return: summary, iTax schedules (CSV) and "mark filed".
 */
class VatReturn extends Page
{
    use ChecksPageAccess, RendersReport;

    protected static ?string $navigationIcon = 'heroicon-o-receipt-percent';
    protected static ?string $navigationGroup = 'Accounting';
    protected static ?string $navigationLabel = 'VAT return';
    protected static ?int $navigationSort = 31;
    protected static ?string $title = 'VAT return (VAT3)';
    protected static string $view = 'finance::filament.pages.report';

    protected static function requiredPermission(): string
    {
        return 'finance.view';
    }

    /** @return array<string, string> last 24 months, most recent first */
    public static function periodOptions(): array
    {
        $options = [];
        $month = today()->startOfMonth();

        for ($i = 0; $i < 24; $i++) {
            $options[$month->format('Y-m')] = $month->format('F Y');
            $month = $month->subMonthNoOverflow();
        }

        return $options;
    }

    protected function filterSchema(): array
    {
        return [Select::make('period')->label('VAT period')->options(static::periodOptions())->required()->selectablePlaceholder(false)->live()];
    }

    protected function defaultFilters(): array
    {
        return ['period' => today()->subMonthNoOverflow()->format('Y-m')];
    }

    protected function period(): string
    {
        $period = (string) $this->filter('period', today()->subMonthNoOverflow()->format('Y-m'));

        return preg_match('/^\d{4}-\d{2}$/', $period) ? $period : today()->format('Y-m');
    }

    public function report(): array
    {
        $r = app(KraVatReportingService::class)->vatReturn($this->period());
        $o = $r['output'];
        $in = $r['input'];

        $rows = [
            ['type' => 'heading', 'cells' => ['Output VAT (sales)']],
            ['type' => 'row', 'cells' => ['Standard-rated sales (16%)', $o['standard']['taxable'], $o['standard']['vat']]],
            ['type' => 'row', 'cells' => ['Zero-rated sales (0%)', $o['zero_rated']['taxable'], null]],
            ['type' => 'row', 'cells' => ['Exempt sales', $o['exempt']['taxable'], null]],
            ['type' => 'subtotal', 'cells' => ['Total sales / output VAT', $r['total_sales'], $r['output_vat']]],
            ['type' => 'heading', 'cells' => ['Input VAT (purchases)']],
            ['type' => 'row', 'cells' => ['Standard-rated purchases (16%)', $in['standard']['taxable'], $in['standard']['vat']]],
            ['type' => 'row', 'cells' => ['Zero-rated purchases (no VAT)', $in['zero_rated']['taxable'], null]],
            ['type' => 'row', 'cells' => ['Exempt purchases (not claimable)', $in['exempt']['taxable'], null]],
            ['type' => 'subtotal', 'cells' => ['Total purchases / input VAT', $r['total_purchases'], $r['input_vat']]],
            ['type' => 'heading', 'cells' => ['VAT computation']],
            ['type' => 'row', 'cells' => ['Output VAT', null, $r['output_vat']]],
            ['type' => 'row', 'cells' => ['Less: input VAT', null, -$r['input_vat']]],
            ['type' => 'row', 'cells' => ['Less: credit brought forward from ' . KraVatReportingService::periodLabel(KraVatReportingService::previousPeriod($r['period'])), null, -$r['credit_brought_forward']]],
            ['type' => 'total', 'cells' => [$r['vat_payable'] > 0 ? 'VAT payable' : 'Credit carried forward', null, $r['vat_payable'] > 0 ? $r['vat_payable'] : $r['credit_carried_forward']]],
        ];

        $warnings = $r['warnings'];

        if ($r['due_date_warning']) {
            array_unshift($warnings, $r['due_date_warning']);
        }

        if ($r['is_overdue']) {
            array_unshift($warnings, 'This return is overdue. KRA charges a late filing penalty (the higher of KES 10,000 or 5% of the tax due) plus interest of 1% per month on unpaid tax.');
        }

        return [
            'title' => 'VAT return — ' . $r['period_label'],
            'subtitle' => sprintf('%s · PIN %s · Due %s', $r['taxpayer_name'], $r['taxpayer_pin'] ?: 'not set', Carbon::parse($r['due_date'])->format('l, d M Y')),
            'filename' => "vat-return-{$r['period']}",
            'columns' => [['label' => 'Item'], ['label' => 'Taxable value', 'align' => 'right', 'money' => true], ['label' => 'VAT', 'align' => 'right', 'money' => true]],
            'rows' => $rows,
            'warnings' => $warnings,
            'status' => $r['status'] === 'filed'
                ? ['ok' => true, 'message' => "Filed on iTax {$r['filed_on']} (acknowledgement {$r['filed_reference']})."]
                : null,
            'summary' => [
                ['label' => 'Output VAT', 'value' => $r['output_vat'], 'money' => true],
                ['label' => 'Input VAT', 'value' => $r['input_vat'], 'money' => true],
                ['label' => $r['vat_payable'] > 0 ? 'VAT payable' : 'Credit c/f', 'value' => $r['vat_payable'] > 0 ? $r['vat_payable'] : $r['credit_carried_forward'], 'money' => true],
                ['label' => 'Due date', 'value' => Carbon::parse($r['due_date'])->format('d M Y')],
            ],
        ];
    }

    protected function extraHeaderActions(): array
    {
        return [
            Action::make('salesSchedule')
                ->label('Sales schedule CSV')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->form([Select::make('category')->options(['standard' => 'Standard rated (16%)', 'zero_rated' => 'Zero rated'])->default('standard')->required()])
                ->action(fn (array $data) => Csv::download(
                    "vat3-sales-{$data['category']}-{$this->period()}.csv",
                    KraVatReportingService::SCHEDULE_HEADERS['sales'],
                    app(KraVatReportingService::class)->salesSchedule($this->period(), $data['category']),
                )),
            Action::make('purchasesSchedule')
                ->label('Purchases schedule CSV')
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->action(fn () => Csv::download(
                    "vat3-purchases-{$this->period()}.csv",
                    KraVatReportingService::SCHEDULE_HEADERS['purchases'],
                    app(KraVatReportingService::class)->purchasesSchedule($this->period()),
                )),
            Action::make('markFiled')
                ->label('Mark period filed')
                ->icon('heroicon-o-check-badge')
                ->visible(fn () => auth()->user()?->can('finance.post') && app(KraVatReportingService::class)->vatReturn($this->period())['status'] !== 'filed')
                ->modalDescription('Record that this return was submitted on iTax. The figures are frozen and the credit carried forward feeds next month.')
                ->form([
                    TextInput::make('reference')->label('iTax acknowledgement number')->required()->maxLength(100),
                    DatePicker::make('filed_on')->label('Filed on')->native(false)->displayFormat('d M Y')->default(today())->required()->maxDate(today()),
                    Toggle::make('lock_books')->label('Lock the books up to the end of this period')->default(true)
                        ->helperText('Recommended: prevents anyone from posting transactions dated in the filed period.'),
                ])
                ->action(function (array $data) {
                    try {
                        app(KraVatReportingService::class)->markFiled($this->period(), $data['reference'], Carbon::parse($data['filed_on'])->toDateString(), (bool) $data['lock_books']);
                        Notification::make()->success()->title('VAT return marked as filed')->send();
                    } catch (AccountingException $e) {
                        Notification::make()->danger()->title('Could not mark the return filed')->body($e->getMessage())->send();
                    }
                }),
        ];
    }
}
