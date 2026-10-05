<?php

namespace Modules\POS\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Core\Services\DocumentNumber;
use Modules\Core\Support\Money;
use Modules\Finance\Services\AuditService;
use Modules\Finance\Services\PostingService;
use Modules\POS\Exceptions\PosException;
use Modules\POS\Models\PosRefund;
use Modules\POS\Models\PosRegister;
use Modules\POS\Models\PosShift;
use Modules\POS\Models\Sale;
use Modules\POS\Models\SaleItem;
use Modules\POS\Models\SalePayment;

/**
 * Opening and closing cashier shifts, cash-up and the Z-report.
 *
 * Cash accounting: the till float is part of "Cash on Hand" already (it is cash moved from
 * the safe into the drawer), so opening a shift posts nothing. At close:
 *     expected cash = opening float + cash taken on sales (net of change) - cash refunds paid out
 *     variance      = counted cash - expected cash
 * A non-zero variance is posted so that Cash on Hand equals the cash physically counted:
 *     overage  (variance > 0): Dr Cash on Hand  / Cr Other Income      (cash over)
 *     shortage (variance < 0): Dr General Expenses / Cr Cash on Hand  (cash short)
 * The posting is sourced to the shift, so it can be traced back from the ledger.
 */
class ShiftService
{
    public function __construct(
        protected PostingService $posting,
        protected AuditService $audit,
    ) {
    }

    public function open(PosRegister $register, float $openingFloat = 0, ?User $cashier = null, ?string $notes = null): PosShift
    {
        $cashier ??= auth()->user();

        if (! $cashier) {
            throw new PosException('Sign in to open a shift.');
        }

        if (! $register->is_active) {
            throw new PosException("Register {$register->name} is inactive.");
        }

        if ($openingFloat < 0) {
            throw new PosException('The opening float cannot be negative.');
        }

        return DB::transaction(function () use ($register, $openingFloat, $cashier, $notes) {
            // Serialise shift opening on this register.
            PosRegister::query()->withoutGlobalScopes()->whereKey($register->id)->lockForUpdate()->first();

            $onRegister = PosShift::query()->withoutGlobalScopes()->open()->where('register_id', $register->id)->with('cashier')->first();

            if ($onRegister) {
                throw new PosException(sprintf(
                    'Register %s already has an open shift (%s, %s). Close it before opening a new one.',
                    $register->name, $onRegister->number, $onRegister->cashier?->name ?? 'another cashier',
                ));
            }

            if ($mine = PosShift::openFor($cashier)) {
                throw new PosException(sprintf(
                    '%s already has an open shift (%s) on register %s. Close it first.',
                    $cashier->name, $mine->number, $mine->register?->name ?? '#' . $mine->register_id,
                ));
            }

            $shift = new PosShift([
                'register_id' => $register->id,
                'user_id' => $cashier->id,
                'location_id' => $register->location_id,
                'opening_float' => Money::round($openingFloat),
                'opening_notes' => $notes,
            ]);
            $shift->forceFill([
                'number' => DocumentNumber::next('SHF'),
                'status' => PosShift::STATUS_OPEN,
                'opened_at' => now(),
            ])->save();

            $this->audit->record($shift, 'opened', sprintf(
                'Shift opened on %s by %s with float %s', $register->name, $cashier->name, Money::format($openingFloat),
            ));

            return $shift->refresh();
        });
    }

    public function close(PosShift $shift, float $countedCash, ?string $notes = null): PosShift
    {
        $user = auth()->user();

        if (! $shift->isOpen()) {
            throw new PosException("Shift {$shift->number} is already closed.");
        }

        if ($user && (int) $shift->user_id !== (int) $user->id && ! $user->can('pos.void')) {
            throw new PosException('Only the cashier on this shift or a supervisor can close it.');
        }

        if ($countedCash < 0) {
            throw new PosException('The counted cash cannot be negative.');
        }

        return DB::transaction(function () use ($shift, $countedCash, $notes, $user) {
            $shift = PosShift::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($shift->id);

            if (! $shift->isOpen()) {
                throw new PosException("Shift {$shift->number} is already closed.");
            }

            $cashSales = $this->cashSales($shift);
            $cashRefunds = $this->cashRefunds($shift);
            $expected = Money::round((float) $shift->opening_float + $cashSales - $cashRefunds);
            $counted = Money::round($countedCash);
            $variance = Money::round($counted - $expected);

            $entryId = null;

            if (! Money::equals($variance, 0)) {
                $amount = abs($variance);
                $lines = $variance > 0
                    ? [
                        ['account' => 'cash_on_hand', 'debit' => $amount, 'description' => "Cash over on shift {$shift->number}"],
                        ['account' => 'other_income', 'credit' => $amount, 'description' => "Cash over on shift {$shift->number}"],
                    ]
                    : [
                        ['account' => 'general_expense', 'debit' => $amount, 'description' => "Cash short on shift {$shift->number}"],
                        ['account' => 'cash_on_hand', 'credit' => $amount, 'description' => "Cash short on shift {$shift->number}"],
                    ];

                $entryId = $this->posting->post(
                    date: now(),
                    description: sprintf('POS cash %s - shift %s', $variance > 0 ? 'over' : 'short', $shift->number),
                    lines: $lines,
                    source: $shift,
                    reference: $shift->number,
                    branchId: $shift->branch_id,
                )->id;
            }

            $shift->forceFill([
                'status' => PosShift::STATUS_CLOSED,
                'closed_at' => now(),
                'closed_by' => $user?->id,
                'cash_sales' => $cashSales,
                'cash_refunds' => $cashRefunds,
                'expected_cash' => $expected,
                'counted_cash' => $counted,
                'variance' => $variance,
                'variance_journal_entry_id' => $entryId,
                'closing_notes' => $notes,
            ])->save();

            $shift->forceFill(['z_report' => $this->zReport($shift)])->save();

            $this->audit->record($shift, 'closed', sprintf(
                'Shift closed: expected %s, counted %s, variance %s', Money::format($expected), Money::format($counted), Money::format($variance),
            ));

            return $shift->refresh();
        });
    }

    /** Cash kept from sales on the shift (tendered less change), excluding voided sales. */
    public function cashSales(PosShift $shift): float
    {
        return Money::round((float) SalePayment::query()
            ->where('method', SalePayment::METHOD_CASH)
            ->where('status', SalePayment::STATUS_COMPLETED)
            ->whereIn('sale_id', Sale::query()->withoutGlobalScopes()->where('shift_id', $shift->id)->completed()->select('id'))
            ->sum('amount'));
    }

    public function cashRefunds(PosShift $shift): float
    {
        return Money::round((float) PosRefund::query()
            ->where('shift_id', $shift->id)
            ->where('method', SalePayment::METHOD_CASH)
            ->sum('total'));
    }

    public function expectedCash(PosShift $shift): float
    {
        if (! $shift->isOpen() && $shift->expected_cash !== null) {
            return (float) $shift->expected_cash;
        }

        return Money::round((float) $shift->opening_float + $this->cashSales($shift) - $this->cashRefunds($shift));
    }

    /**
     * End-of-shift report: takings by payment method, VAT by category, voids, refunds,
     * cash-up and best sellers.
     *
     * @return array<string, mixed>
     */
    public function zReport(PosShift $shift): array
    {
        $shift->loadMissing(['register', 'cashier', 'location']);

        $sales = Sale::query()->withoutGlobalScopes()->where('shift_id', $shift->id);
        $completedIds = (clone $sales)->completed()->pluck('id');
        $voided = (clone $sales)->where('status', Sale::STATUS_VOIDED)->get(['id', 'number', 'total', 'void_reason']);

        $completed = Sale::query()->withoutGlobalScopes()->whereIn('id', $completedIds);

        $payments = SalePayment::query()
            ->whereIn('sale_id', $completedIds)
            ->where('status', SalePayment::STATUS_COMPLETED)
            ->selectRaw('method, count(*) as count, sum(amount) as amount')
            ->groupBy('method')
            ->get()
            ->mapWithKeys(fn ($row) => [$row->method => [
                'label' => SalePayment::METHODS[$row->method] ?? $row->method,
                'count' => (int) $row->count,
                'amount' => Money::round((float) $row->amount),
            ]])
            ->all();

        $vat = SaleItem::query()
            ->whereIn('sale_id', $completedIds)
            ->selectRaw('tax_category, sum(net) as net, sum(vat) as vat, sum(total) as gross')
            ->groupBy('tax_category')
            ->get()
            ->mapWithKeys(fn ($row) => [$row->tax_category => [
                'net' => Money::round((float) $row->net),
                'vat' => Money::round((float) $row->vat),
                'gross' => Money::round((float) $row->gross),
            ]])
            ->all();

        $refunds = PosRefund::query()->where('shift_id', $shift->id)->get();

        $topItems = SaleItem::query()
            ->whereIn('sale_id', $completedIds)
            ->selectRaw('product_id, description, sum(quantity) as quantity, sum(total) as total')
            ->groupBy('product_id', 'description')
            ->orderByDesc('total')
            ->limit(10)
            ->get()
            ->map(fn ($row) => [
                'description' => $row->description,
                'quantity' => round((float) $row->quantity, 3),
                'total' => Money::round((float) $row->total),
            ])
            ->all();

        $grossSales = Money::round((float) (clone $completed)->sum('total'));
        $refundTotal = Money::round((float) $refunds->sum('total'));

        return [
            'shift' => $shift->number,
            'register' => $shift->register?->name,
            'location' => $shift->location?->name,
            'cashier' => $shift->cashier?->name,
            'opened_at' => $shift->opened_at?->toDateTimeString(),
            'closed_at' => $shift->closed_at?->toDateTimeString(),
            'sales_count' => $completedIds->count(),
            'gross_sales' => $grossSales,
            'net_sales' => Money::round((float) (clone $completed)->sum('subtotal')),
            'vat_total' => Money::round((float) (clone $completed)->sum('vat_total')),
            'discount_total' => Money::round((float) (clone $completed)->sum('discount_total')),
            'payments' => $payments,
            'vat_by_category' => $vat,
            'voids' => [
                'count' => $voided->count(),
                'total' => Money::round((float) $voided->sum('total')),
                'sales' => $voided->map(fn ($s) => ['number' => $s->number, 'total' => (float) $s->total, 'reason' => $s->void_reason])->all(),
            ],
            'refunds' => [
                'count' => $refunds->count(),
                'total' => $refundTotal,
                'by_method' => $refunds->groupBy('method')->map(fn ($rows) => Money::round((float) $rows->sum('total')))->all(),
            ],
            'takings_after_refunds' => Money::round($grossSales - $refundTotal),
            'cash' => [
                'opening_float' => Money::round((float) $shift->opening_float),
                'cash_sales' => $this->cashSales($shift),
                'cash_refunds' => $this->cashRefunds($shift),
                'expected' => $this->expectedCash($shift),
                'counted' => $shift->counted_cash !== null ? (float) $shift->counted_cash : null,
                'variance' => $shift->variance !== null ? (float) $shift->variance : null,
            ],
            'top_items' => $topItems,
        ];
    }
}
