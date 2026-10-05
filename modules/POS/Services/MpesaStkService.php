<?php

namespace Modules\POS\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Modules\Core\Payments\Daraja;
use Modules\Core\Services\Settings;
use Modules\Core\Support\Money;
use Modules\Finance\Models\MpesaTransaction;
use Modules\POS\Exceptions\PosException;
use Modules\POS\Models\PosMpesaRequest;
use Modules\POS\Models\PosShift;

/**
 * Lipa na M-Pesa Online (STK Push) at the till, using the tenant's own Daraja app.
 *
 * Flow: initiate() stores a pending request and sends the prompt to the customer's phone;
 * Safaricom calls POST /pos/mpesa/stk-callback/{token} with the result; handleCallback()
 * marks the request success/failed and records the receipt as an MpesaTransaction
 * (source "stk", unmatched until CheckoutService applies it to the sale). The terminal polls
 * the request status.
 *
 * The callback URL carries a random per-tenant secret (setting "pos.mpesa_callback_token");
 * callbacks with any other token are rejected.
 */
class MpesaStkService
{
    public const TOKEN_KEY = 'pos.mpesa_callback_token';

    public function __construct(protected Settings $settings)
    {
    }

    public function isConfigured(): bool
    {
        foreach (['mpesa.consumer_key', 'mpesa.consumer_secret', 'mpesa.shortcode', 'mpesa.passkey'] as $key) {
            if (blank($this->settings->get($key))) {
                return false;
            }
        }

        return true;
    }

    public function client(): Daraja
    {
        if (! $this->isConfigured()) {
            throw new PosException('M-Pesa STK Push is not set up. Add the Daraja consumer key, secret, shortcode and passkey in Settings, or enter the M-Pesa code manually.');
        }

        return new Daraja(
            (string) $this->settings->get('mpesa.consumer_key'),
            (string) $this->settings->get('mpesa.consumer_secret'),
            (string) $this->settings->get('mpesa.shortcode'),
            (string) $this->settings->get('mpesa.passkey'),
            (string) $this->settings->get('mpesa.environment', 'sandbox'),
            (string) $this->settings->get('mpesa.shortcode_type', 'paybill'),
        );
    }

    public function callbackToken(): string
    {
        $token = $this->settings->get(self::TOKEN_KEY);

        if (blank($token)) {
            $token = Str::random(48);
            $this->settings->set(self::TOKEN_KEY, $token);
        }

        return (string) $token;
    }

    public function verifyToken(?string $token): bool
    {
        $expected = $this->settings->get(self::TOKEN_KEY);

        return filled($expected) && filled($token) && hash_equals((string) $expected, (string) $token);
    }

    public function callbackUrl(): string
    {
        return route('pos.mpesa.stk-callback', ['token' => $this->callbackToken()]);
    }

    public function initiate(string $phone, float $amount, ?PosShift $shift = null, ?string $clientUuid = null, ?string $accountReference = null): PosMpesaRequest
    {
        $amount = Money::round($amount);

        if ($amount < 1) {
            throw new PosException('The M-Pesa amount must be at least KES 1.');
        }

        if (abs($amount - round($amount)) > 0.001) {
            throw new PosException('M-Pesa prompts are for whole shillings. Take the cents in cash.');
        }

        try {
            $msisdn = Daraja::normalizePhone($phone);
        } catch (\InvalidArgumentException) {
            throw new PosException("{$phone} is not a valid Safaricom number. Use the format 07XXXXXXXX.");
        }

        $client = $this->client();

        $request = PosMpesaRequest::create([
            'shift_id' => $shift?->id,
            'user_id' => auth()->id(),
            'client_uuid' => $clientUuid,
            'phone' => $msisdn,
            'amount' => $amount,
            'account_reference' => $accountReference ?: mb_substr(Str::slug($this->settings->companyName(), ''), 0, 12) ?: 'POS',
        ]);

        try {
            $response = $client->stkPush($msisdn, $amount, (string) $request->account_reference, 'POS payment', $this->callbackUrl());
        } catch (\Throwable $e) {
            $request->forceFill([
                'status' => PosMpesaRequest::STATUS_FAILED,
                'result_desc' => mb_substr($e->getMessage(), 0, 255),
                'completed_at' => now(),
            ])->save();

            throw new PosException('Could not send the M-Pesa prompt: ' . $e->getMessage());
        }

        $request->forceFill([
            'checkout_request_id' => $response['CheckoutRequestID'] ?? null,
            'merchant_request_id' => $response['MerchantRequestID'] ?? null,
        ])->save();

        return $request->refresh();
    }

    /** Cashier gave up waiting. A late success callback is still recorded (see handleCallback). */
    public function cancel(PosMpesaRequest $request): PosMpesaRequest
    {
        if ($request->isPending()) {
            $request->forceFill([
                'status' => PosMpesaRequest::STATUS_CANCELLED,
                'result_desc' => 'Cancelled at the till',
                'completed_at' => now(),
            ])->save();
        }

        return $request;
    }

    /**
     * Process a Daraja STK callback. Idempotent: a repeated callback for the same request is ignored.
     *
     * @param array<string, mixed> $payload
     */
    public function handleCallback(array $payload): ?PosMpesaRequest
    {
        $callback = $payload['Body']['stkCallback'] ?? null;

        if (! is_array($callback) || empty($callback['CheckoutRequestID'])) {
            Log::warning('POS STK callback without CheckoutRequestID', ['payload' => $payload]);

            return null;
        }

        return DB::transaction(function () use ($callback, $payload) {
            $request = PosMpesaRequest::query()
                ->where('checkout_request_id', (string) $callback['CheckoutRequestID'])
                ->lockForUpdate()
                ->first();

            if (! $request) {
                Log::warning('POS STK callback for an unknown request', ['checkout_request_id' => $callback['CheckoutRequestID']]);

                return null;
            }

            if ($request->result_code !== null) {
                return $request; // already processed
            }

            $code = (string) ($callback['ResultCode'] ?? '');
            $description = mb_substr((string) ($callback['ResultDesc'] ?? ''), 0, 255);

            if ($code !== '0') {
                $request->forceFill([
                    'status' => $code === PosMpesaRequest::RESULT_CANCELLED_BY_USER ? PosMpesaRequest::STATUS_CANCELLED : PosMpesaRequest::STATUS_FAILED,
                    'result_code' => $code,
                    'result_desc' => $description,
                    'raw_callback' => $payload,
                    'completed_at' => now(),
                ])->save();

                return $request;
            }

            $meta = Daraja::callbackMetadata($callback['CallbackMetadata']['Item'] ?? []);
            $receipt = strtoupper((string) ($meta['MpesaReceiptNumber'] ?? ''));
            $amount = Money::round($meta['Amount'] ?? $request->amount);
            $time = isset($meta['TransactionDate'])
                ? Carbon::createFromFormat('YmdHis', (string) $meta['TransactionDate'], 'Africa/Nairobi')
                : now();

            if ($receipt === '') {
                throw new PosException('Successful STK callback without an M-Pesa receipt number.');
            }

            $transaction = MpesaTransaction::query()->where('trans_id', $receipt)->first()
                ?? MpesaTransaction::create([
                    'trans_id' => $receipt,
                    'transaction_type' => 'STK Push',
                    'amount' => $amount,
                    'shortcode' => $this->settings->get('mpesa.shortcode'),
                    'bill_ref_number' => $request->account_reference,
                    'msisdn' => isset($meta['PhoneNumber']) ? (string) $meta['PhoneNumber'] : $request->phone,
                    'transaction_time' => $time,
                    'source' => 'stk',
                    'status' => MpesaTransaction::STATUS_UNMATCHED,
                    'payload' => $payload,
                ]);

            $request->forceFill([
                'status' => PosMpesaRequest::STATUS_SUCCESS,
                'result_code' => $code,
                'result_desc' => $description,
                'mpesa_receipt' => $receipt,
                'amount' => $amount,
                'transaction_date' => $time,
                'mpesa_transaction_id' => $transaction->id,
                'raw_callback' => $payload,
                'completed_at' => now(),
            ])->save();

            return $request;
        });
    }
}
