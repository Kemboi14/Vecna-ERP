<?php

namespace Modules\Purchasing\Filament\Concerns;

use Filament\Notifications\Notification;
use Filament\Support\Exceptions\Halt;
use Modules\Core\Support\Money;
use Modules\Finance\Exceptions\AccountingException;
use Modules\Finance\Services\VatCalculationService;
use Modules\Inventory\Exceptions\InsufficientStockException;
use Modules\Purchasing\Exceptions\PurchasingException;

/**
 * Shared helpers for purchasing pages: run a service call and turn domain errors into
 * notifications (never a 500), and compute live line totals for repeaters.
 */
trait InteractsWithPurchasing
{
    /**
     * Run a workflow call. Returns its result, or null after showing the error.
     */
    protected function attempt(callable $callback, ?string $success = null, bool $halt = false): mixed
    {
        try {
            $result = $callback();
        } catch (PurchasingException|AccountingException|InsufficientStockException|\InvalidArgumentException $e) {
            Notification::make()->title('Could not complete the action')->body($e->getMessage())->danger()->persistent()->send();

            if ($halt) {
                throw new Halt();
            }

            return null;
        }

        $success && Notification::make()->title($success)->success()->send();

        return $result ?? true;
    }

    /**
     * Totals for repeater lines (unit costs excl. VAT).
     *
     * @param array<int, array<string, mixed>>|null $lines
     * @return array{net: float, vat: float, total: float}
     */
    public static function lineTotals(?array $lines): array
    {
        $vat = app(VatCalculationService::class);
        $totals = ['net' => 0.0, 'vat' => 0.0, 'total' => 0.0];

        foreach ($lines ?? [] as $line) {
            $amounts = $vat->line(
                (float) ($line['quantity'] ?? 0),
                (float) ($line['unit_cost'] ?? 0),
                (float) ($line['discount_percent'] ?? 0),
                ($line['tax_category'] ?? null) ?: 'standard',
                false,
            );
            $totals['net'] += $amounts['net'];
            $totals['vat'] += $amounts['vat'];
            $totals['total'] += $amounts['gross'];
        }

        return array_map(fn ($v) => Money::round($v), $totals);
    }

    public static function totalsSummary(?array $lines, float $withholding = 0): string
    {
        $t = static::lineTotals($lines);
        $text = sprintf('Net %s  ·  VAT %s  ·  Total %s', Money::format($t['net']), Money::format($t['vat']), Money::format($t['total']));

        if ($withholding > 0) {
            $text .= '  ·  Less WHT ' . Money::format($withholding) . '  ·  Payable ' . Money::format($t['total'] - $withholding);
        }

        return $text;
    }

    public static function lineAmount(?string $quantity, ?string $unitCost, ?string $discount, ?string $category): string
    {
        $amounts = app(VatCalculationService::class)->line((float) $quantity, (float) $unitCost, (float) $discount, $category ?: 'standard', false);

        return Money::format($amounts['gross']);
    }
}
