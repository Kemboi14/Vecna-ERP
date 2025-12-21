<?php

namespace App\Services;

use App\Models\SaasPayment;
use App\Models\SaasInvoice;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class MpesaService
{
    protected $consumerKey;
    protected $consumerSecret;
    protected $shortcode;
    protected $passkey;
    protected $callbackUrl;
    protected $environment;

    public function __construct()
    {
        $this->consumerKey = config('services.mpesa.consumer_key');
        $this->consumerSecret = config('services.mpesa.consumer_secret');
        $this->shortcode = config('services.mpesa.shortcode');
        $this->passkey = config('services.mpesa.passkey');
        $this->callbackUrl = config('services.mpesa.callback_url');
        $this->environment = config('services.mpesa.environment', 'sandbox');
    }

    /**
     * Get base URL based on environment
     */
    protected function getBaseUrl(): string
    {
        return $this->environment === 'production'
            ? 'https://api.safaricom.co.ke'
            : 'https://sandbox.safaricom.co.ke';
    }

    /**
     * Generate access token for M-Pesa API
     */
    public function getAccessToken(): ?string
    {
        $cacheKey = 'mpesa_access_token';

        return Cache::remember($cacheKey, 3500, function () {
            try {
                $url = $this->getBaseUrl() . '/oauth/v1/generate?grant_type=client_credentials';
                
                $response = Http::withBasicAuth($this->consumerKey, $this->consumerSecret)
                    ->get($url);

                if ($response->successful()) {
                    return $response->json('access_token');
                }

                Log::error('M-Pesa token generation failed', ['response' => $response->json()]);
                return null;
            } catch (\Exception $e) {
                Log::error('M-Pesa token exception', ['error' => $e->getMessage()]);
                return null;
            }
        });
    }

    /**
     * Initiate STK Push (Lipa na M-Pesa Online)
     * For tenant subscription payments
     */
    public function stkPush(string $phoneNumber, float $amount, string $accountReference, string $description): array
    {
        $accessToken = $this->getAccessToken();
        
        if (!$accessToken) {
            return [
                'success' => false,
                'message' => 'Failed to get M-Pesa access token',
            ];
        }

        $timestamp = now()->format('YmdHis');
        $password = base64_encode($this->shortcode . $this->passkey . $timestamp);
        
        // Format phone number (254XXXXXXXXX)
        $phone = $this->formatPhoneNumber($phoneNumber);

        $url = $this->getBaseUrl() . '/mpesa/stkpush/v1/processrequest';

        try {
            $response = Http::withToken($accessToken)
                ->post($url, [
                    'BusinessShortCode' => $this->shortcode,
                    'Password' => $password,
                    'Timestamp' => $timestamp,
                    'TransactionType' => 'CustomerPayBillOnline',
                    'Amount' => (int) ceil($amount), // M-Pesa requires integer
                    'PartyA' => $phone,
                    'PartyB' => $this->shortcode,
                    'PhoneNumber' => $phone,
                    'CallBackURL' => $this->callbackUrl,
                    'AccountReference' => $accountReference,
                    'TransactionDesc' => $description,
                ]);

            $data = $response->json();

            if ($response->successful() && isset($data['ResponseCode']) && $data['ResponseCode'] == '0') {
                return [
                    'success' => true,
                    'message' => 'STK Push sent successfully',
                    'checkout_request_id' => $data['CheckoutRequestID'],
                    'merchant_request_id' => $data['MerchantRequestID'],
                ];
            }

            Log::warning('M-Pesa STK Push failed', ['response' => $data]);

            return [
                'success' => false,
                'message' => $data['errorMessage'] ?? $data['ResponseDescription'] ?? 'STK Push failed',
                'error_code' => $data['errorCode'] ?? $data['ResponseCode'] ?? null,
            ];

        } catch (\Exception $e) {
            Log::error('M-Pesa STK Push exception', ['error' => $e->getMessage()]);
            
            return [
                'success' => false,
                'message' => 'Failed to initiate payment: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Query STK Push status
     */
    public function stkQuery(string $checkoutRequestId): array
    {
        $accessToken = $this->getAccessToken();
        
        if (!$accessToken) {
            return [
                'success' => false,
                'message' => 'Failed to get M-Pesa access token',
            ];
        }

        $timestamp = now()->format('YmdHis');
        $password = base64_encode($this->shortcode . $this->passkey . $timestamp);

        $url = $this->getBaseUrl() . '/mpesa/stkpushquery/v1/query';

        try {
            $response = Http::withToken($accessToken)
                ->post($url, [
                    'BusinessShortCode' => $this->shortcode,
                    'Password' => $password,
                    'Timestamp' => $timestamp,
                    'CheckoutRequestID' => $checkoutRequestId,
                ]);

            $data = $response->json();

            return [
                'success' => $response->successful(),
                'data' => $data,
            ];

        } catch (\Exception $e) {
            Log::error('M-Pesa STK Query exception', ['error' => $e->getMessage()]);
            
            return [
                'success' => false,
                'message' => $e->getMessage(),
            ];
        }
    }

    /**
     * Handle M-Pesa callback
     */
    public function handleCallback(array $callbackData): bool
    {
        try {
            $resultCode = $callbackData['Body']['stkCallback']['ResultCode'] ?? null;
            $checkoutRequestId = $callbackData['Body']['stkCallback']['CheckoutRequestID'] ?? null;

            if ($resultCode === 0) {
                // Payment successful
                $callbackMetadata = $callbackData['Body']['stkCallback']['CallbackMetadata']['Item'] ?? [];
                
                $mpesaReceiptNumber = null;
                $amount = null;
                $phoneNumber = null;
                
                foreach ($callbackMetadata as $item) {
                    if ($item['Name'] === 'MpesaReceiptNumber') {
                        $mpesaReceiptNumber = $item['Value'];
                    } elseif ($item['Name'] === 'Amount') {
                        $amount = $item['Value'];
                    } elseif ($item['Name'] === 'PhoneNumber') {
                        $phoneNumber = $item['Value'];
                    }
                }

                // Find payment record by checkout_request_id in metadata
                $payment = SaasPayment::whereJsonContains('metadata->checkout_request_id', $checkoutRequestId)->first();

                if ($payment) {
                    $payment->update([
                        'status' => 'completed',
                        'mpesa_receipt_number' => $mpesaReceiptNumber,
                        'phone_number' => $phoneNumber,
                        'payment_date' => now(),
                        'metadata' => array_merge($payment->metadata ?? [], [
                            'mpesa_callback' => $callbackData,
                        ]),
                    ]);

                    $payment->markAsCompleted();
                }

                return true;
            } else {
                // Payment failed or cancelled
                $payment = SaasPayment::whereJsonContains('metadata->checkout_request_id', $checkoutRequestId)->first();

                if ($payment) {
                    $payment->update([
                        'status' => 'failed',
                        'metadata' => array_merge($payment->metadata ?? [], [
                            'mpesa_callback' => $callbackData,
                            'result_desc' => $callbackData['Body']['stkCallback']['ResultDesc'] ?? 'Payment failed',
                        ]),
                    ]);
                }

                return false;
            }

        } catch (\Exception $e) {
            Log::error('M-Pesa callback processing failed', [
                'error' => $e->getMessage(),
                'callback' => $callbackData,
            ]);
            
            return false;
        }
    }

    /**
     * Format phone number to M-Pesa standard (254XXXXXXXXX)
     */
    protected function formatPhoneNumber(string $phone): string
    {
        // Remove spaces, hyphens, and plus signs
        $phone = preg_replace('/[\s\-\+]/', '', $phone);

        // If starts with 0, replace with 254
        if (substr($phone, 0, 1) === '0') {
            return '254' . substr($phone, 1);
        }

        // If starts with 254, keep as is
        if (substr($phone, 0, 3) === '254') {
            return $phone;
        }

        // Otherwise assume it's just the number without prefix
        return '254' . $phone;
    }

    /**
     * Initiate payment for invoice using STK Push
     */
    public function payInvoice(SaasInvoice $invoice, string $phoneNumber): array
    {
        $amount = $invoice->amount - $invoice->amount_paid;
        
        if ($amount <= 0) {
            return [
                'success' => false,
                'message' => 'Invoice is already paid',
            ];
        }

        $result = $this->stkPush(
            $phoneNumber,
            $amount,
            $invoice->invoice_number,
            'Vecna ERP Subscription - ' . $invoice->subscription_plan
        );

        if ($result['success']) {
            // Create pending payment record
            $payment = SaasPayment::create([
                'saas_invoice_id' => $invoice->id,
                'tenant_id' => $invoice->tenant_id,
                'amount' => $amount,
                'payment_method' => 'mpesa',
                'phone_number' => $this->formatPhoneNumber($phoneNumber),
                'status' => 'pending',
                'metadata' => [
                    'checkout_request_id' => $result['checkout_request_id'],
                    'merchant_request_id' => $result['merchant_request_id'],
                ],
            ]);

            return array_merge($result, ['payment_id' => $payment->id]);
        }

        return $result;
    }
}
