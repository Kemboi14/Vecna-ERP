<?php

namespace Modules\Sales\Filament\Support;

use Filament\Forms;
use Filament\Infolists;
use Filament\Tables;
use Illuminate\Database\Eloquent\Builder;
use Modules\Core\Support\Money;
use Modules\Sales\Support\LineCalculator;

/**
 * Reusable table columns, filters and infolist entries for sales documents.
 */
final class DocumentTable
{
    public static function money(string $name, ?string $label = null): Tables\Columns\TextColumn
    {
        return Tables\Columns\TextColumn::make($name)
            ->label($label)
            ->formatStateUsing(fn ($state) => Money::format($state))
            ->alignEnd()
            ->sortable();
    }

    /** @param class-string $model */
    public static function status(string $model): Tables\Columns\TextColumn
    {
        return Tables\Columns\TextColumn::make('status')
            ->badge()
            ->formatStateUsing(fn ($state) => $model::STATUSES[$state] ?? $state)
            ->color(fn ($state) => $model::statusColor($state));
    }

    /** @param class-string $model */
    public static function statusFilter(string $model): Tables\Filters\SelectFilter
    {
        return Tables\Filters\SelectFilter::make('status')->options($model::STATUSES)->multiple();
    }

    public static function dateFilter(string $column, string $label = 'Date'): Tables\Filters\Filter
    {
        return Tables\Filters\Filter::make($column)
            ->label($label)
            ->form([
                Forms\Components\DatePicker::make('from')->label("{$label} from"),
                Forms\Components\DatePicker::make('until')->label("{$label} to"),
            ])
            ->query(fn (Builder $query, array $data) => $query
                ->when($data['from'] ?? null, fn (Builder $q, $d) => $q->whereDate($column, '>=', $d))
                ->when($data['until'] ?? null, fn (Builder $q, $d) => $q->whereDate($column, '<=', $d)))
            ->indicateUsing(fn (array $data) => array_filter([
                ($data['from'] ?? null) ? "{$label} from " . \Illuminate\Support\Carbon::parse($data['from'])->format('d M Y') : null,
                ($data['until'] ?? null) ? "{$label} to " . \Illuminate\Support\Carbon::parse($data['until'])->format('d M Y') : null,
            ]));
    }

    public static function moneyEntry(string $name, ?string $label = null): Infolists\Components\TextEntry
    {
        return Infolists\Components\TextEntry::make($name)->label($label)->formatStateUsing(fn ($state) => Money::format($state));
    }

    /** @param class-string $model */
    public static function statusEntry(string $model): Infolists\Components\TextEntry
    {
        return Infolists\Components\TextEntry::make('status')
            ->badge()
            ->formatStateUsing(fn ($state) => $model::STATUSES[$state] ?? $state)
            ->color(fn ($state) => $model::statusColor($state));
    }

    public static function linesEntry(string $relation = 'items'): Infolists\Components\RepeatableEntry
    {
        return Infolists\Components\RepeatableEntry::make($relation)
            ->hiddenLabel()
            ->schema([
                Infolists\Components\TextEntry::make('description')->columnSpan(3),
                Infolists\Components\TextEntry::make('quantity')->label('Qty')
                    ->formatStateUsing(fn ($state) => rtrim(rtrim(number_format((float) $state, 3), '0'), '.')),
                self::moneyEntry('unit_price', 'Unit price'),
                Infolists\Components\TextEntry::make('discount_percent')->label('Disc.')
                    ->formatStateUsing(fn ($state) => (float) $state > 0 ? rtrim(rtrim(number_format((float) $state, 2), '0'), '.') . '%' : '-'),
                Infolists\Components\TextEntry::make('tax_category')->label('VAT')
                    ->formatStateUsing(fn ($state) => LineCalculator::categoryCode($state) . ' - ' . config("kenya.vat.categories.{$state}.label", $state)),
                self::moneyEntry('net_amount', 'Net'),
                self::moneyEntry('line_total', 'Amount'),
            ])
            ->columns(9)
            ->columnSpanFull();
    }

    /** @return array<int, Infolists\Components\TextEntry> */
    public static function totalsEntries(): array
    {
        return [
            self::moneyEntry('subtotal', 'Subtotal (excl. VAT)'),
            self::moneyEntry('discount_total', 'Discount given'),
            self::moneyEntry('vat_total', 'VAT'),
            self::moneyEntry('total', 'Total')->weight('bold'),
        ];
    }
}
