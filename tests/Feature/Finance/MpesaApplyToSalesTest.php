<?php

namespace Tests\Feature\Finance;

use Modules\CRM\Models\Customer;
use Modules\Finance\Exceptions\AccountingException;
use Modules\Finance\Models\MpesaTransaction;
use Modules\Finance\Services\Ledger;
use Modules\Finance\Services\MpesaReconciliationService;
use Tests\TestCase;

/**
 * Integration with the Sales module's PaymentService contract. Skipped when Sales is not installed.
 */
class MpesaApplyToSalesTest extends TestCase
{
    protected ?array $tenantModules = ['Inventory', 'Finance', 'CRM', 'Sales'];

    public function test_c2b_payment_is_applied_as_customer_receipt(): void
    {
        if (! class_exists(MpesaReconciliationService::PAYMENT_SERVICE)) {
            $this->markTestSkipped('Sales module not installed.');
        }

        $this->enterTenant();
        $service = app(MpesaReconciliationService::class);
        $customer = Customer::create(['name' => 'Jane Wanjiru']);

        $tx = MpesaTransaction::fromC2bPayload([
            'TransID' => 'SJK7APPLY1', 'TransTime' => now('Africa/Nairobi')->subHour()->format('YmdHis'), 'TransAmount' => '1500',
            'BillRefNumber' => $customer->code, 'MSISDN' => '254712345678', 'FirstName' => 'JANE',
        ]);

        $this->assertTrue($service->canApply());
        $receipt = $service->applyToCustomer($tx, $service->suggest($tx)['customer']);

        $tx->refresh();
        $this->assertSame(MpesaTransaction::STATUS_MATCHED, $tx->status);
        $this->assertSame($receipt->getMorphClass(), $tx->matched_type);
        $this->assertSame($receipt->getKey(), (int) $tx->matched_id);
        $this->assertEqualsWithDelta(1500, app(Ledger::class)->account('mpesa')->balance(), 0.001);
        $this->assertEqualsWithDelta(-1500, $customer->balance(), 0.001); // unallocated credit on account

        $this->expectException(AccountingException::class);
        $service->applyToCustomer($tx, $customer);
    }
}
