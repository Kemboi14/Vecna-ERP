<?php

namespace Modules\Sales\Filament\Support;

use Filament\Forms;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Illuminate\Support\HtmlString;
use Modules\Core\Support\Money;
use Modules\CRM\Models\Customer;
use Modules\Finance\Services\VatCalculationService;
use Modules\Inventory\Models\Location;
use Modules\Inventory\Models\Product;
use Modules\Sales\Support\LineCalculator;
use Modules\Sales\Support\SalesDefaults;

/**
 * Shared form schema for quotations, orders and invoices: header + line repeater + live totals.
 */
final class DocumentForm
{
    /**
     * @param array<int, Forms\Components\Component> $dateFields
     * @return array<int, Forms\Components\Component>
     */
    public static function schema(array $dateFields, string $referenceLabel = 'Customer reference / LPO'): array
    {
        return [
            Forms\Components\Section::make('Details')
                ->schema([
                    Forms\Components\Select::make('customer_id')
                        ->label('Customer')
                        ->options(fn () => Customer::query()->active()->orderBy('name')->pluck('name', 'id'))
                        ->searchable()
                        ->required()
                        ->live()
                        ->helperText(fn (Get $get) => self::customerHint($get('customer_id'))),
                    Forms\Components\Select::make('location_id')
                        ->label('Stock location')
                        ->options(fn () => Location::query()->active()->orderBy('name')->pluck('name', 'id'))
                        ->default(fn () => SalesDefaults::locationId())
                        ->helperText('Goods are issued from this location when the invoice is issued.'),
                    ...$dateFields,
                    Forms\Components\TextInput::make('reference')->label($referenceLabel)->maxLength(255),
                    Forms\Components\Toggle::make('prices_include_vat')
                        ->label('Prices include VAT')
                        ->default(fn () => SalesDefaults::pricesIncludeVat())
                        ->live()
                        ->inline(false),
                ])
                ->columns(3),

            Forms\Components\Section::make('Lines')
                ->schema([
                    self::linesRepeater(),
                    Forms\Components\Placeholder::make('totals')
                        ->hiddenLabel()
                        ->content(fn (Get $get) => self::totalsHtml($get('lines') ?? [], (bool) $get('prices_include_vat'))),
                ]),

            Forms\Components\Section::make('Notes')
                ->schema([
                    Forms\Components\Textarea::make('notes')->label('Notes to customer')->rows(3),
                    Forms\Components\Textarea::make('terms')->label('Terms')->rows(3),
                ])
                ->columns(2)
                ->collapsible(),
        ];
    }

    public static function linesRepeater(): Forms\Components\Repeater
    {
        return Forms\Components\Repeater::make('lines')
            ->hiddenLabel()
            ->schema([
                Forms\Components\Select::make('product_id')
                    ->label('Product / service')
                    ->options(fn () => Product::query()->active()->orderBy('name')->get()
                        ->mapWithKeys(fn (Product $p) => [$p->id => $p->sku ? "{$p->name} ({$p->sku})" : $p->name]))
                    ->searchable()
                    ->placeholder('Free-text line')
                    ->live()
                    ->afterStateUpdated(function ($state, Set $set) {
                        if ($product = Product::query()->find($state)) {
                            $set('description', $product->name);
                            $set('unit_price', (float) $product->selling_price);
                            $set('tax_category', $product->tax_category ?: VatCalculationService::STANDARD);
                        }
                    })
                    ->columnSpan(4),
                Forms\Components\TextInput::make('description')->required()->maxLength(255)->columnSpan(8),
                Forms\Components\TextInput::make('quantity')->numeric()->required()->default(1)->minValue(0.001)->live(onBlur: true)->columnSpan(2),
                Forms\Components\TextInput::make('unit_price')->label('Unit price')->numeric()->required()->minValue(0)->prefix('KES')->live(onBlur: true)->columnSpan(3),
                Forms\Components\TextInput::make('discount_percent')->label('Disc. %')->numeric()->default(0)->minValue(0)->maxValue(100)->live(onBlur: true)->columnSpan(2),
                Forms\Components\Select::make('tax_category')
                    ->label('VAT')
                    ->options(VatCalculationService::categoryOptions())
                    ->default(VatCalculationService::STANDARD)
                    ->required()
                    ->selectablePlaceholder(false)
                    ->live()
                    ->columnSpan(3),
                Forms\Components\Placeholder::make('line_amount')
                    ->label('Amount')
                    ->content(fn (Get $get) => Money::format(app(VatCalculationService::class)->line(
                        (float) $get('quantity'), (float) $get('unit_price'), (float) $get('discount_percent'),
                        $get('tax_category') ?: VatCalculationService::STANDARD, (bool) $get('../../prices_include_vat'),
                    )['gross']))
                    ->columnSpan(2),
            ])
            ->columns(12)
            ->defaultItems(1)
            ->minItems(1)
            ->reorderable()
            ->addActionLabel('Add line')
            ->live();
    }

    /** @param array<int|string, array<string, mixed>> $lines */
    public static function totalsHtml(array $lines, bool $pricesIncludeVat): HtmlString
    {
        $calc = app(LineCalculator::class)->calculate(array_values($lines), $pricesIncludeVat, strict: false);
        $t = $calc['totals'];
        $rows = '';

        foreach ($calc['by_category'] as $category => $amounts) {
            $label = e((string) config("kenya.vat.categories.{$category}.label", $category));
            $rows .= "<tr><td class='py-0.5 text-gray-500'>{$label}: net " . e(Money::format($amounts['net'])) . '</td><td class="py-0.5 text-right text-gray-500">VAT ' . e(Money::format($amounts['vat'])) . '</td></tr>';
        }

        return new HtmlString(
            '<div class="flex justify-end"><table class="text-sm w-full max-w-md">'
            . $rows
            . ($t['discount_total'] > 0 ? '<tr><td class="py-0.5">Discount given</td><td class="text-right">' . e(Money::format($t['discount_total'])) . '</td></tr>' : '')
            . '<tr><td class="py-0.5">Subtotal (excl. VAT)</td><td class="text-right">' . e(Money::format($t['subtotal'])) . '</td></tr>'
            . '<tr><td class="py-0.5">VAT</td><td class="text-right">' . e(Money::format($t['vat_total'])) . '</td></tr>'
            . '<tr class="font-bold border-t"><td class="py-1">Total</td><td class="text-right">' . e(Money::format($t['total'])) . '</td></tr>'
            . '</table></div>'
        );
    }

    public static function customerHint(mixed $customerId): ?string
    {
        $customer = filled($customerId) ? Customer::query()->find($customerId) : null;

        if (! $customer) {
            return null;
        }

        $hint = 'Balance ' . Money::format($customer->balance()) . " · Terms {$customer->termsDays()} days";

        if ($customer->credit_limit !== null) {
            $hint .= ' · Available credit ' . Money::format($customer->availableCredit());
        }

        return $hint . ($customer->kra_pin ? " · PIN {$customer->kra_pin}" : ' · No KRA PIN on file');
    }

    /** Form state for an existing document's lines. */
    public static function linesState(iterable $items): array
    {
        $lines = [];

        foreach ($items as $item) {
            $lines[] = $item->toLineInput();
        }

        return $lines;
    }
}
