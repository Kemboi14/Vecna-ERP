<?php

namespace Modules\POS\Services;

use Illuminate\Support\Facades\DB;
use Modules\Core\Support\Money;
use Modules\Finance\Models\MpesaTransaction;
use Modules\Finance\Services\AuditService;
use Modules\Finance\Services\PostingService;
use Modules\Finance\Services\VatCalculationService;
use Modules\Inventory\Services\InventoryService;
use Modules\POS\Exceptions\PosException;
use Modules\POS\Models\Sale;
use Modules\POS\Models\SalePayment;

/**
 * Cancels a POS sale entirely: reverses its journal entry, VAT register rows and stock issue.
 *
 * Rules: needs the "pos.void" permission; a sale with refunds cannot be voided; cashiers and
 * supervisors may void only sales from today on a shift that is still open (Owners may void
 * any sale - use a refund for goods brought back later).
 *
 * M-Pesa receipts on a voided sale are released (status back to "unmatched") so the same
 * payment can be applied to the corrected sale, or refunded/ignored by the accountant.
 */
class VoidService
{
    public function __construct(
        protected PostingService $posting,
        protected VatCalculationService $vat,
        protected InventoryService $inventory,
        protected AuditService $audit,
    ) {
    }

    public function void(Sale $sale, string $reason): Sale
    {
        $user = auth()->user();
        $reason = trim($reason);

        if (! $user || ! $user->can('pos.void')) {
            throw new PosException('You do not have permission to void sales. Ask a supervisor.');
        }

        if (mb_strlen($reason) < 3) {
            throw new PosException('Give a reason for voiding the sale.');
        }

        return DB::transaction(function () use ($sale, $reason, $user) {
            $sale = Sale::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($sale->id);
            $sale->load('shift');

            if ($sale->isVoided()) {
                throw new PosException("Sale {$sale->number} is already voided.");
            }

            if (! $sale->canBeVoided()) {
                throw new PosException("Sale {$sale->number} has refunds and cannot be voided. Refund the remaining items instead.");
            }

            if (! $user->isOwner() && (! $sale->sold_at->isToday() || ! $sale->shift?->isOpen())) {
                throw new PosException("Sale {$sale->number} is from a closed shift or an earlier day. Only the Owner can void it; use a refund instead.");
            }

            $this->posting->reverseForSource($sale, "Void: {$reason}");
            $this->vat->reverseForSource($sale, now(), "{$sale->number}-VOID");
            $this->inventory->reverseFor($sale, "Void of {$sale->number}");

            foreach ($sale->payments()->where('status', SalePayment::STATUS_COMPLETED)->get() as $payment) {
                $payment->forceFill(['status' => SalePayment::STATUS_REVERSED])->save();

                if ($payment->mpesa_transaction_id) {
                    MpesaTransaction::query()->whereKey($payment->mpesa_transaction_id)->first()?->forceFill([
                        'status' => MpesaTransaction::STATUS_UNMATCHED,
                        'matched_type' => null,
                        'matched_id' => null,
                        'matched_at' => null,
                        'matched_by' => null,
                        'notes' => "Released from voided POS sale {$sale->number}",
                    ])->save();
                }
            }

            $sale->forceFill([
                'status' => Sale::STATUS_VOIDED,
                'voided_at' => now(),
                'voided_by' => $user->id,
                'void_reason' => mb_substr($reason, 0, 255),
            ])->save();

            $this->audit->record($sale, 'voided', "Voided {$sale->number} (" . Money::format($sale->total) . "): {$reason}");

            return $sale->refresh();
        });
    }
}
