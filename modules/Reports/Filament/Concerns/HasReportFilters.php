<?php

namespace Modules\Reports\Filament\Concerns;

use Filament\Forms;
use Filament\Forms\Form;
use Modules\Core\Support\Plan;
use Modules\Inventory\Models\Location;

/**
 * Date range + branch filter shared by report pages. Results refresh as filters change.
 */
trait HasReportFilters
{
    /** @var array{from?: string, to?: string, branch_id?: int|null} */
    public ?array $filters = [];

    public static function canAccess(): bool
    {
        return Plan::allows('reports') && (bool) auth()->user()?->can('reports.view');
    }

    public function mount(): void
    {
        $this->form->fill([
            'from' => now()->startOfMonth()->toDateString(),
            'to' => now()->toDateString(),
            'branch_id' => auth()->user()?->seesAllBranches() ? null : auth()->user()?->branch_id,
        ]);
    }

    public function form(Form $form): Form
    {
        return $form->statePath('filters')->columns(4)->schema([
            Forms\Components\DatePicker::make('from')->required()->live()->maxDate(fn (Forms\Get $get) => $get('to')),
            Forms\Components\DatePicker::make('to')->required()->live(),
            Forms\Components\Select::make('branch_id')->label('Branch')->placeholder('All branches')->live()
                ->options(fn () => Location::query()->whereNull('parent_id')->orderBy('name')->pluck('name', 'id'))
                ->disabled(fn () => ! auth()->user()?->seesAllBranches()),
            Forms\Components\Select::make('preset')->label('Quick range')->dehydrated(false)->live()
                ->options(['today' => 'Today', 'week' => 'This week', 'month' => 'This month', 'last_month' => 'Last month', 'year' => 'This year'])
                ->afterStateUpdated(function ($state, Forms\Set $set) {
                    [$from, $to] = match ($state) {
                        'today' => [now(), now()],
                        'week' => [now()->startOfWeek(), now()],
                        'last_month' => [now()->subMonthNoOverflow()->startOfMonth(), now()->subMonthNoOverflow()->endOfMonth()],
                        'year' => [now()->startOfYear(), now()],
                        default => [now()->startOfMonth(), now()],
                    };
                    $set('from', $from->toDateString());
                    $set('to', $to->toDateString());
                }),
        ]);
    }

    protected function from(): string
    {
        return $this->filters['from'] ?? now()->startOfMonth()->toDateString();
    }

    protected function to(): string
    {
        return $this->filters['to'] ?? now()->toDateString();
    }

    protected function branchId(): ?int
    {
        $user = auth()->user();

        if ($user && ! $user->seesAllBranches()) {
            return $user->branch_id;
        }

        return ($this->filters['branch_id'] ?? null) ? (int) $this->filters['branch_id'] : null;
    }

    protected function download(string $name, string $csv): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        return response()->streamDownload(fn () => print($csv), $name . '-' . $this->from() . '-to-' . $this->to() . '.csv', ['Content-Type' => 'text/csv']);
    }
}
