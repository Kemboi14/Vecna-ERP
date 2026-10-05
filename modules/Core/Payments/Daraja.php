<?php

namespace Modules\Core\Payments;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Minimal Safaricom Daraja (M-Pesa) API client.
 *
 * Used centrally for Vecna subscription billing (STK Push) and per tenant for
 * collecting customer payments (C2B and STK Push) with the tenant's own shortcode.
 */
class Daraja
{
    public function __construct(
        protected string $consumerKey,
        protected string $consumerSecret,
        protected string $shortcode,
        protected ?string $passkey = null,
        protected string $environment = 'sandbox',
        protected string $shortcodeType = 'paybill',
    ) {
    }

    public static function fromConfig(): self
    {
        $config = config('services.mpesa');

        foreach (['key', 'secret', 'shortcode'] as $required) {
            if (empty($config[$required])) {
                throw new RuntimeException("M-Pesa is not configured: services.mpesa.{$required} is missing.");
            }
        }

        return new self(
            $config['key'], $config['secret'], (string) $config['shortcode'], $config['passkey'] ?? null,
            $config['env'] ?? 'sandbox', $config['shortcode_type'] ?? 'paybill',
        );
    }

    public function baseUrl(): string
    {
        return $this->environment === 'production'
            ? 'https://api.safaricom.co.ke'
            : 'https://sandbox.safaricom.co.ke';
    }

    public function accessToken(): string
    {
        $cacheKey = 'mpesa_token_' . md5($this->consumerKey . $this->environment);

        return Cache::remember($cacheKey, now()->addMinutes(50), function () {
            $response = Http::withBasicAuth($this->consumerKey, $this->consumerSecret)
                ->timeout(30)
                ->get($this->baseUrl() . '/oauth/v1/generate', ['grant_type' => 'client_credentials']);

            if (! $response->successful() || ! $response->json('access_token')) {
                throw new RuntimeException('M-Pesa authentication failed: ' . $response->body());
            }

            return (string) $response->json('access_token');
        });
    }

    /**
     * Lipa na M-Pesa Online (STK Push).
     *
     * @return array{MerchantRequestID: string, CheckoutRequestID: string, ResponseCode: string, CustomerMessage?: string}
     */
    public function stkPush(string $phone, int|float $amount, string $accountReference, string $description, string $callbackUrl): array
    {
        if (! $this->passkey) {
            throw new RuntimeException('M-Pesa passkey is required for STK Push.');
        }

        $timestamp = now('Africa/Nairobi')->format('YmdHis');

        $response = Http::withToken($this->accessToken())
            ->timeout(30)
            ->post($this->baseUrl() . '/mpesa/stkpush/v1/processrequest', [
                'BusinessShortCode' => $this->shortcode,
                'Password' => base64_encode($this->shortcode . $this->passkey . $timestamp),
                'Timestamp' => $timestamp,
                'TransactionType' => $this->shortcodeType === 'till' ? 'CustomerBuyGoodsOnline' : 'CustomerPayBillOnline',
                'Amount' => (int) ceil((float) $amount),
                'PartyA' => self::normalizePhone($phone),
                'PartyB' => $this->shortcode,
                'PhoneNumber' => self::normalizePhone($phone),
                'CallBackURL' => $callbackUrl,
                'AccountReference' => mb_substr($accountReference, 0, 12),
                'TransactionDesc' => mb_substr($description, 0, 13),
            ]);

        if (! $response->successful() || (string) $response->json('ResponseCode') !== '0') {
            throw new RuntimeException('M-Pesa STK Push failed: ' . ($response->json('errorMessage') ?? $response->body()));
        }

        return $response->json();
    }

    /**
     * Register C2B confirmation/validation URLs for a paybill or till.
     */
    public function registerC2bUrls(string $confirmationUrl, string $validationUrl): array
    {
        $response = Http::withToken($this->accessToken())
            ->timeout(30)
            ->post($this->baseUrl() . '/mpesa/c2b/v1/registerurl', [
                'ShortCode' => $this->shortcode,
                'ResponseType' => 'Completed',
                'ConfirmationURL' => $confirmationUrl,
                'ValidationURL' => $validationUrl,
            ]);

        if (! $response->successful()) {
            throw new RuntimeException('M-Pesa C2B URL registration failed: ' . $response->body());
        }

        return $response->json();
    }

    /**
     * Convert 07XXXXXXXX, 01XXXXXXXX, +2547..., 2547... to 2547XXXXXXXX / 2541XXXXXXXX.
     */
    public static function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        if (str_starts_with($digits, '0') && strlen($digits) === 10) {
            $digits = '254' . substr($digits, 1);
        } elseif (strlen($digits) === 9 && in_array($digits[0], ['7', '1'], true)) {
            $digits = '254' . $digits;
        }

        if (! preg_match('/^254[17]\d{8}$/', $digits)) {
            throw new \InvalidArgumentException("Invalid Kenyan phone number: {$phone}");
        }

        return $digits;
    }

    /**
     * Flatten an STK callback's CallbackMetadata.Item list into name => value.
     *
     * @param array<int, array{Name: string, Value?: mixed}> $items
     * @return array<string, mixed>
     */
    public static function callbackMetadata(array $items): array
    {
        $flat = [];

        foreach ($items as $item) {
            if (isset($item['Name'])) {
                $flat[$item['Name']] = $item['Value'] ?? null;
            }
        }

        return $flat;
    }
}
