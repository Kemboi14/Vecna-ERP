<?php

namespace Tests\Feature\POS;

use Illuminate\Support\Facades\Http;
use Modules\Core\Services\Settings;
use Modules\Finance\Models\MpesaTransaction;
use Modules\Inventory\Models\Product;
use Modules\POS\Exceptions\PosException;
use Modules\POS\Models\PosMpesaRequest;
use Modules\POS\Models\PosShift;
use Modules\POS\Services\CheckoutService;
use Modules\POS\Services\MpesaStkService;

class MpesaStkTest extends PosTestCase
{
    protected PosShift $shift;

    protected function configure(bool $openShop = true): void
    {
        if ($openShop) {
            $this->shift = $this->setUpShop();
        }

        app(Settings::class)->setMany([
            'mpesa.consumer_key' => 'key',
            'mpesa.consumer_secret' => 'secret',
            'mpesa.shortcode' => '174379',
            'mpesa.passkey' => 'passkey',
            'mpesa.environment' => 'sandbox',
        ]);

        Http::fake([
            'sandbox.safaricom.co.ke/oauth/*' => Http::response(['access_token' => 'tok', 'expires_in' => 3599]),
            'sandbox.safaricom.co.ke/mpesa/stkpush/*' => Http::sequence()
                ->push(['MerchantRequestID' => 'MR-1', 'CheckoutRequestID' => 'ws_CO_123', 'ResponseCode' => '0', 'CustomerMessage' => 'Success'])
                ->push(['MerchantRequestID' => 'MR-2', 'CheckoutRequestID' => 'ws_CO_456', 'ResponseCode' => '0', 'CustomerMessage' => 'Success']),
        ]);
    }

    protected function callbackUrl(string $token): string
    {
        return 'http://' . $this->tenant()->domains()->value('domain') . '/pos/mpesa/stk-callback/' . $token;
    }

    protected function successPayload(string $checkoutId = 'ws_CO_123', float $amount = 580): array
    {
        return ['Body' => ['stkCallback' => [
            'MerchantRequestID' => 'MR-1',
            'CheckoutRequestID' => $checkoutId,
            'ResultCode' => 0,
            'ResultDesc' => 'The service request is processed successfully.',
            'CallbackMetadata' => ['Item' => [
                ['Name' => 'Amount', 'Value' => $amount],
                ['Name' => 'MpesaReceiptNumber', 'Value' => 'TJK9XY12AB'],
                ['Name' => 'TransactionDate', 'Value' => 20261005101530],
                ['Name' => 'PhoneNumber', 'Value' => 254712345678],
            ]],
        ]]];
    }

    public function test_stk_success_callback_records_payment_that_pays_the_sale(): void
    {
        $this->configure();
        $product = $this->stockedProduct(['name' => 'Cooking Oil 1L', 'sku' => 'oil', 'selling_price' => 580], 5, 400);
        $stk = app(MpesaStkService::class);

        $request = $stk->initiate('0712345678', 580, $this->shift);
        $this->assertSame(PosMpesaRequest::STATUS_PENDING, $request->status);
        $this->assertSame('ws_CO_123', $request->checkout_request_id);
        $this->assertSame('254712345678', $request->phone);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'stkpush') && str_contains($r['CallBackURL'], $stk->callbackToken()));

        $this->postJson($this->callbackUrl($stk->callbackToken()), $this->successPayload())
            ->assertOk()->assertJson(['ResultCode' => 0]);
        // Safaricom retries: idempotent.
        $this->postJson($this->callbackUrl($stk->callbackToken()), $this->successPayload())->assertOk();

        $request->refresh();
        $this->assertSame(PosMpesaRequest::STATUS_SUCCESS, $request->status);
        $this->assertSame('TJK9XY12AB', $request->mpesa_receipt);
        $this->assertSame(1, MpesaTransaction::query()->count());
        $transaction = MpesaTransaction::query()->firstOrFail();
        $this->assertSame('stk', $transaction->source);
        $this->assertSame(MpesaTransaction::STATUS_UNMATCHED, $transaction->status);

        $sale = app(CheckoutService::class)->complete([['product_id' => $product->id, 'quantity' => 1]], [
            ['method' => 'mpesa', 'amount' => 580, 'mpesa_request_id' => $request->id],
        ], null, $this->shift);

        $this->assertSame('TJK9XY12AB', $sale->payments->first()->reference);
        $this->assertSame($sale->id, $request->fresh()->sale_id);
        $this->assertSame(MpesaTransaction::STATUS_MATCHED, $transaction->fresh()->status);
        $this->assertEqualsWithDelta(580.0, $this->balance('mpesa'), 0.001);

        // The same STK payment cannot pay twice.
        $this->expectException(PosException::class);
        app(CheckoutService::class)->complete([['product_id' => $product->id, 'quantity' => 1]], [
            ['method' => 'mpesa', 'amount' => 580, 'mpesa_request_id' => $request->id],
        ], null, $this->shift);
    }

    public function test_cancelled_and_failed_callbacks(): void
    {
        $this->configure();
        $stk = app(MpesaStkService::class);
        $request = $stk->initiate('0712345678', 100, $this->shift);

        $this->postJson($this->callbackUrl($stk->callbackToken()), ['Body' => ['stkCallback' => [
            'MerchantRequestID' => 'MR-1', 'CheckoutRequestID' => 'ws_CO_123', 'ResultCode' => 1032, 'ResultDesc' => 'Request cancelled by user',
        ]]])->assertOk();

        $request->refresh();
        $this->assertSame(PosMpesaRequest::STATUS_CANCELLED, $request->status);
        $this->assertSame('1032', $request->result_code);
        $this->assertSame(0, MpesaTransaction::query()->count());

        $second = $stk->initiate('0712345678', 100, $this->shift);
        $this->postJson($this->callbackUrl($stk->callbackToken()), ['Body' => ['stkCallback' => [
            'MerchantRequestID' => 'MR-2', 'CheckoutRequestID' => 'ws_CO_456', 'ResultCode' => 1, 'ResultDesc' => 'The balance is insufficient for the transaction.',
        ]]])->assertOk();
        $this->assertSame(PosMpesaRequest::STATUS_FAILED, $second->fresh()->status);
    }

    public function test_callback_with_wrong_token_is_rejected(): void
    {
        $this->configure();
        $stk = app(MpesaStkService::class);
        $request = $stk->initiate('0712345678', 580, $this->shift);

        $this->postJson($this->callbackUrl('forged-token'), $this->successPayload())->assertForbidden();

        $this->assertSame(PosMpesaRequest::STATUS_PENDING, $request->fresh()->status);
        $this->assertSame(0, MpesaTransaction::query()->count());
    }

    public function test_initiate_validates_amount_phone_and_configuration(): void
    {
        $this->shift = $this->setUpShop();

        try {
            app(MpesaStkService::class)->initiate('0712345678', 100, $this->shift);
            $this->fail('STK sent without credentials.');
        } catch (PosException $e) {
            $this->assertStringContainsString('not set up', $e->getMessage());
        }

        $this->configure(openShop: false);

        try {
            app(MpesaStkService::class)->initiate('0712345678', 99.5, $this->shift);
            $this->fail('Fractional STK amount accepted.');
        } catch (PosException $e) {
            $this->assertStringContainsString('whole shillings', $e->getMessage());
        }

        $this->expectException(PosException::class);
        app(MpesaStkService::class)->initiate('12345', 100, $this->shift);
    }
}
