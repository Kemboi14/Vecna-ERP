<?php

namespace Modules\Reports\Filament\Pages;

use Filament\Actions\Action;
use Filament\Forms;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Pages\Page;
use Modules\Core\Support\Plan;
use Modules\Inventory\Models\Location;
use Modules\Reports\Services\ReportService;

class StockValuation extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $navigationIcon = 'heroicon-o-archive-box';

    protected static ?string $navigationGroup = 'Reports';

    protected static ?int $navigationSort = 3;

    protected static ?string $title = 'Stock valuation';

    protected static string $view = 'reports::filament.pages.stock-valuation';

    public ?array $filters = [];

    protected const COLUMNS = ['SKU' => 'sku', 'Product' => 'name', 'Category' => 'category', 'On hand' => 'on_hand', 'Avg cost' => 'cost_price', 'Value at cost' => 'cost_value', 'Selling price' => 'selling_price', 'Retail value' => 'retail_value'];

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user !== null && Plan::allows('inventory') && ($user->can('reports.view') || $user->can('inventory.view'));
    }

    public function mount(): void
    {
        $this->form->fill(['location_id' => null, 'slow_days' => 60]);
    }

    public function form(Form $form): Form
    {
        return $form->statePath('filters')->columns(4)->schema([
            Forms\Components\Select::make('location_id')->label('Location')->placeholder('All locations')->live()
                ->options(fn () => Location::query()->orderBy('name')->pluck('name', 'id')),
            Forms\Components\Select::make('slow_days')->label('Slow movers: no sale in')->live()
                ->options([30 => '30 days', 60 => '60 days', 90 => '90 days', 180 => '180 days']),
        ]);
    }

    public function getViewData(): array
    {
        $service = app(ReportService::class);
        $rows = $service->stockValuation(($this->filters['location_id'] ?? null) ? (int) $this->filters['location_id'] : null);

        return [
            'rows' => $rows->filter(fn ($r) => $r->on_hand != 0)->values(),
            'totals' => ['cost' => $rows->sum('cost_value'), 'retail' => $rows->sum('retail_value'), 'items' => $rows->where('on_hand', '>', 0)->count()],
            'ledger' => \Modules\Finance\Models\Account::query()->where('system_key', 'inventory')->first()?->balance(),
            'slow' => $service->slowMovers((int) ($this->filters['slow_days'] ?? 60))->take(25),
        ];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('csv')->label('Export CSV')->icon('heroicon-o-arrow-down-tray')->color('gray')
                ->action(fn () => response()->streamDownload(fn () => print(ReportService::csv(
                    app(ReportService::class)->stockValuation(($this->filters['location_id'] ?? null) ? (int) $this->filters['location_id'] : null), self::COLUMNS,
                )), 'stock-valuation-' . now()->toDateString() . '.csv', ['Content-Type' => 'text/csv'])),
        ];
    }
}
