<?php

namespace App\Http\Controllers\Billing;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Modules\Core\Models\Tenant;
use Symfony\Component\HttpFoundation\Response;

class MpesaWebhookController
{
    public function __invoke(Request $request): Response
    {
        $payload = $request->all();

        Log::info('M-Pesa webhook received', [
            'payload' => $payload,
            'raw' => $request->getContent(),
        ]);

        // Minimal validation: ensure required keys exist
        if (! isset($payload['ResultCode'], $payload['TransactionID'], $payload['MerchantRequestID'])) {
            Log::warning('M-Pesa webhook missing required fields', ['payload' => $payload]);
            return response()->json(['ResultCode' => 1, 'ResultDesc' => 'Invalid payload'], 400);
        }

        $resultCode = (int) $payload['ResultCode'];
        $transactionId = $payload['TransactionID'];

        // Simple convention: map MerchantRequestID to tenant.id for demo purposes
        // In production, you’d store the mapping during STK push initiation
        $tenantId = $payload['MerchantRequestID'] ?? null;
        $tenant = $tenantId ? Tenant::find($tenantId) : null;

        if (! $tenant) {
            Log::warning('Tenant not found for M-Pesa webhook', ['tenant_id' => $tenantId]);
            return response()->json(['ResultCode' => 1, 'ResultDesc' => 'Tenant not found'], 404);
        }

        if ($resultCode === 0) {
            // Payment succeeded
            $tenant->update([
                'subscription_status' => 'active',
                'grace_ends_at' => null,
                'suspended_at' => null,
            ]);
            Log::info('Tenant subscription activated via M-Pesa webhook', [
                'tenant_id' => $tenant->id,
                'transaction_id' => $transactionId,
            ]);
        } else {
            // Payment failed
            $tenant->update([
                'subscription_status' => 'past_due',
                'grace_ends_at' => now()->addDays(7),
            ]);
            Log::warning('Tenant subscription marked past_due via M-Pesa webhook', [
                'tenant_id' => $tenant->id,
                'transaction_id' => $transactionId,
                'result_code' => $resultCode,
            ]);
        }

        return response()->json(['ResultCode' => 0, 'ResultDesc' => 'Accepted']);
    }
}
