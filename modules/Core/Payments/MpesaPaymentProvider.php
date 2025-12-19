<?php

namespace Modules\Core\Payments;

use Modules\Core\Models\Tenant;

class MpesaPaymentProvider implements BillingProvider
{
    protected string $consumerKey;
    protected string $consumerSecret;
    protected string $shortCode;
    protected string $baseUrl;

    public function __construct()
    {
        $this->consumerKey = config('services.mpesa.key');
        $this->consumerSecret = config('services.mpesa.secret');
        $this->shortCode = config('services.mpesa.shortcode');
        $this->baseUrl = config('services.mpesa.env') === 'production'
            ? 'https://api.safaricom.co.ke'
            : 'https://sandbox.safaricom.co.ke';
    }

    public function providerKey(): string
    {
        return 'mpesa';
    }

    public function createCustomer(Tenant $tenant): array
    {
        return [
            'success' => false,
            'message' => 'M-Pesa billing customer provisioning not implemented yet.',
        ];
    }

    public function createSubscription(Tenant $tenant, int $planId): array
    {
        return [
            'success' => false,
            'message' => 'M-Pesa subscription billing not implemented yet.',
        ];
    }

    public function cancelSubscription(Tenant $tenant): array
    {
        return [
            'success' => false,
            'message' => 'M-Pesa subscription cancellation not implemented yet.',
        ];
    }

    public function initiateStkPush(string $phoneNumber, float $amount, string $accountReference, string $transactionDesc): array
    {
        // Placeholder for M-Pesa STK Push logic
        // 1. Get Access Token
        // 2. Prepare Payload
        // 3. Send Request to Safaricom

        return [
            'success' => true,
            'merchant_request_id' => 'mock_id_' . uniqid(),
            'message' => 'STK Push initiated successfully.',
        ];
    }

    public function verifyTransaction(string $checkoutRequestId): bool
    {
        // Placeholder for checking transaction status
        return true;
    }
}
