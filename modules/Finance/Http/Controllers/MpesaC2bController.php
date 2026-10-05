<?php

namespace Modules\Finance\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Modules\Core\Services\Settings;
use Modules\Finance\Models\MpesaTransaction;

/**
 * Safaricom Daraja C2B callbacks for the workspace's own paybill / till.
 *
 * The URL token (Settings "mpesa.c2b_token") authenticates Safaricom's calls: Daraja does not
 * sign C2B callbacks, so the URL is the secret. Responses use Daraja's JSON format.
 */
class MpesaC2bController
{
    public function validation(Request $request, string $token, Settings $settings): JsonResponse
    {
        if (! $this->tokenIsValid($token, $settings)) {
            return $this->rejected('Invalid token', 403);
        }

        $amount = (float) $request->input('TransAmount', 0);

        if ($amount <= 0) {
            return response()->json(['ResultCode' => 'C2B00013', 'ResultDesc' => 'Rejected']);
        }

        return $this->accepted();
    }

    public function confirmation(Request $request, string $token, Settings $settings): JsonResponse
    {
        if (! $this->tokenIsValid($token, $settings)) {
            return $this->rejected('Invalid token', 403);
        }

        $payload = $request->json()->all() ?: $request->all();

        if (blank($payload['TransID'] ?? null)) {
            return $this->rejected('Missing TransID', 422);
        }

        try {
            MpesaTransaction::fromC2bPayload($payload);
        } catch (\Throwable $e) {
            Log::error('M-Pesa C2B confirmation could not be stored', ['tenant' => tenant()?->getTenantKey(), 'trans_id' => $payload['TransID'], 'error' => $e->getMessage()]);

            return $this->rejected('Could not record the payment', 500);
        }

        return $this->accepted();
    }

    protected function tokenIsValid(string $token, Settings $settings): bool
    {
        $expected = (string) $settings->get('mpesa.c2b_token');

        return $expected !== '' && hash_equals($expected, $token);
    }

    protected function accepted(): JsonResponse
    {
        return response()->json(['ResultCode' => 0, 'ResultDesc' => 'Accepted']);
    }

    protected function rejected(string $reason, int $status): JsonResponse
    {
        return response()->json(['ResultCode' => 1, 'ResultDesc' => 'Rejected: ' . $reason], $status);
    }
}
