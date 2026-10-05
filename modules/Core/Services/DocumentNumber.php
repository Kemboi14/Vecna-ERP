<?php

namespace Modules\Core\Services;

use Illuminate\Support\Facades\DB;
use Modules\Core\Models\DocumentSequence;

/**
 * Concurrency-safe sequential document numbers, reset each year.
 * DocumentNumber::next('INV') => "INV-2026-00001".
 */
class DocumentNumber
{
    public const PREFIXES = [
        'INV' => 'Sales invoice',
        'QUO' => 'Quotation',
        'SO' => 'Sales order',
        'RCT' => 'Customer receipt',
        'CN' => 'Credit note',
        'POS' => 'POS sale',
        'SHF' => 'POS shift',
        'PRF' => 'POS refund',
        'PO' => 'Purchase order',
        'GRN' => 'Goods received note',
        'BILL' => 'Supplier bill',
        'PAY' => 'Supplier payment',
        'EXP' => 'Expense',
        'JE' => 'Journal entry',
        'PR' => 'Payroll run',
        'ADJ' => 'Stock adjustment',
        'TRF' => 'Stock transfer',
        'CUS' => 'Customer',
        'SUP' => 'Supplier',
        'LEAD' => 'Lead',
        'EMP' => 'Employee',
    ];

    public static function next(string $type, ?\DateTimeInterface $date = null, int $padding = 5): string
    {
        $period = ($date ?? now())->format('Y');

        $number = DB::transaction(function () use ($type, $period) {
            $sequence = DocumentSequence::query()
                ->where('type', $type)
                ->where('period', $period)
                ->lockForUpdate()
                ->first();

            if (! $sequence) {
                $sequence = DocumentSequence::create(['type' => $type, 'period' => $period, 'last_number' => 0]);
            }

            $sequence->increment('last_number');

            return $sequence->last_number;
        });

        return sprintf('%s-%s-%s', $type, $period, str_pad((string) $number, $padding, '0', STR_PAD_LEFT));
    }

    /**
     * Master-data codes without a year (CUS-00001, SUP-00001, EMP-00001).
     */
    public static function code(string $type, int $padding = 5): string
    {
        $number = DB::transaction(function () use ($type) {
            $sequence = DocumentSequence::query()->where('type', $type)->where('period', 'all')->lockForUpdate()->first()
                ?? DocumentSequence::create(['type' => $type, 'period' => 'all', 'last_number' => 0]);

            $sequence->increment('last_number');

            return $sequence->last_number;
        });

        return sprintf('%s-%s', $type, str_pad((string) $number, $padding, '0', STR_PAD_LEFT));
    }
}
