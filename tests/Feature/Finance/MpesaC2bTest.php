<?php

namespace Tests\Feature\Finance;

use Modules\Core\Services\Settings;
use Modules\CRM\Models\Customer;
use Modules\Finance\Exceptions\AccountingException;
use Modules\Finance\Models\MpesaTransaction;
use Modules\Finance\Services\MpesaReconciliationService;
use Tests\TestCase;

class MpesaC2bTest extends TestCase
{
    protected ?array $tenantModules = ['Inventory', 'Finance', 'CRM'];

    protected function payload(array $overrides = []): array
    {
        return $overrides + [
            'TransactionType' => 'Pay Bill',
            'TransID' => 'SJK7ABCD12',
            'TransTime' => '20260915143005',
            'TransAmount' => '2500.00',
            'BusinessShortCode' => '600123',
            'BillRefNumber' => 'cus-00001',
            'MSISDN' => '254712345678',
            'FirstName' => 'JANE',
            'MiddleName' => '',
            'LastName' => 'WANJIRU',
        ];
    }

    protected function url(string $endpoint, string $token): string
    {
        return 'http://' . tenant()->domains->first()->domain . "/api/mpesa/c2b/{$endpoint}/{$token}";
    }

    public function test_confirmation_is_stored_idempotently_and_bad_tokens_are_rejected(): void
    {
        $this->enterTenant();
        $token = app(MpesaReconciliationService::class)->c2bToken();

        $this->postJson($this->url('validation', $token), $this->payload())
            ->assertOk()->assertExactJson(['ResultCode' => 0, 'ResultDesc' => 'Accepted']);

        $this->postJson($this->url('confirmation', $token), $this->payload())
            ->assertOk()->assertExactJson(['ResultCode' => 0, 'ResultDesc' => 'Accepted']);

        // Safaricom retries: the same TransID must not create a second payment.
        $this->postJson($this->url('confirmation', $token), $this->payload(['TransAmount' => '9999']))
            ->assertOk()->assertJson(['ResultCode' => 0]);

        $this->assertSame(1, MpesaTransaction::query()->count());
        $tx = MpesaTransaction::query()->sole();
        $this->assertEqualsWithDelta(2500, (float) $tx->amount, 0.001);
        $this->assertSame('JANE WANJIRU', $tx->payer_name);
        $this->assertSame(MpesaTransaction::STATUS_UNMATCHED, $tx->status);
        $this->assertSame('2026-09-15 14:30:05', $tx->transaction_time->timezone('Africa/Nairobi')->format('Y-m-d H:i:s'));

        $this->postJson($this->url('confirmation', 'wrong-token'), $this->payload(['TransID' => 'SJK7ZZZZ99']))
            ->assertForbidden()->assertJson(['ResultCode' => 1]);
        $this->postJson($this->url('validation', 'wrong-token'), $this->payload())->assertForbidden();
        $this->assertSame(1, MpesaTransaction::query()->count());
    }

    public function test_callbacks_are_rejected_until_a_token_is_configured(): void
    {
        $this->enterTenant();
        app(Settings::class)->set('mpesa.c2b_token', null);

        $this->postJson($this->url('confirmation', 'anything'), $this->payload())->assertForbidden();
        $this->assertSame(0, MpesaTransaction::query()->count());
    }

    public function test_rotating_the_token_invalidates_the_old_url(): void
    {
        $this->enterTenant();
        $service = app(MpesaReconciliationService::class);
        $old = $service->c2bToken();
        $new = $service->c2bToken(rotate: true);

        $this->assertNotSame($old, $new);
        $this->postJson($this->url('confirmation', $old), $this->payload())->assertForbidden();
        $this->postJson($this->url('confirmation', $new), $this->payload())->assertOk();
        $this->assertStringEndsWith("/api/mpesa/c2b/confirmation/{$new}", $service->c2bUrls()['confirmation']);
    }

    public function test_suggestions_ignore_and_apply_guard(): void
    {
        $this->enterTenant();
        $service = app(MpesaReconciliationService::class);
        $byCode = Customer::create(['name' => 'Jane Wanjiru']);
        $byPhone = Customer::create(['name' => 'Otieno Agrovet', 'phone' => '0722 000111']);

        $tx = MpesaTransaction::fromC2bPayload($this->payload(['BillRefNumber' => strtolower($byCode->code)]));
        $this->assertTrue($service->suggest($tx)['customer']->is($byCode));

        $tx2 = MpesaTransaction::fromC2bPayload($this->payload(['TransID' => 'SJK7PHONE1', 'BillRefNumber' => '0722000111']));
        $this->assertTrue($service->suggest($tx2)['customer']->is($byPhone));

        $tx3 = MpesaTransaction::fromC2bPayload($this->payload(['TransID' => 'SJK7NONE01', 'BillRefNumber' => 'XYZ', 'MSISDN' => 'hashed']));
        $this->assertNull($service->suggest($tx3)['customer']);

        $service->ignore($tx3, 'Owner top-up, not a sale');
        $this->assertSame(MpesaTransaction::STATUS_IGNORED, $tx3->fresh()->status);
        $this->assertSame(2, $service->unmatched()->count());

        // The Sales module is not installed in this workspace: applying explains why instead of failing.
        $this->assertFalse($service->canApply());
        $this->expectException(AccountingException::class);
        $service->applyToCustomer($tx, $byCode);
    }
}
