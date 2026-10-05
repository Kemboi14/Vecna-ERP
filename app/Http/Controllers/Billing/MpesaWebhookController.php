<?php

namespace App\Http\Controllers\Billing;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Modules\Core\Models\SubscriptionPayment;
use Modules\Core\Payments\Daraja;
use Modules\Core\Services\SubscriptionService;

/**
 * Daraja STK Push callback for Vecna subscription payments.
 *
 * The callback URL embeds a secret (vecna.billing.mpesa_callback_secret) because Daraja
 * does not sign callbacks. Payments are matched by CheckoutRequestID and processed once.
 */
class MpesaWebhookController extends Controller
{
    public function __invoke(Request $request, string $secret, SubscriptionService $subscriptions): JsonResponse
    {
        $expected = (string) config('vecna.billing.mpesa_callback_secret');

        if ($expected === '' || ! hash_equals($expected, $secret)) {
            Log::warning('Rejected M-Pesa billing callback with an invalid secret.', ['ip' => $request->ip()]);

            return response()->json(['ResultCode' => 1, 'ResultDesc' => 'Rejected'], 403);
        }

        $callback = $request->input('Body.stkCallback');

        if (! is_array($callback) || empty($callback['CheckoutRequestID'])) {
            return response()->json(['ResultCode' => 1, 'ResultDesc' => 'Invalid payload'], 422);
        }

        $payment = SubscriptionPayment::query()
            ->where('provider', 'mpesa')
            ->where('reference', $callback['CheckoutRequestID'])
            ->first();

        if (! $payment) {
            Log::warning('M-Pesa billing callback for an unknown checkout request.', ['checkout' => $callback['CheckoutRequestID']]);

            // Acknowledge so Safaricom stops retrying; nothing to apply.
            return response()->json(['ResultCode' => 0, 'ResultDesc' => 'Accepted']);
        }

        $resultCode = (int) ($callback['ResultCode'] ?? 1);
        $meta = Daraja::callbackMetadata($callback['CallbackMetadata']['Item'] ?? []);
        $raw = ['callback' => $callback];

        if ($resultCode === 0) {
            $paid = (float) ($meta['Amount'] ?? 0);

            if ($paid + 0.009 < (float) $payment->amount) {
                $subscriptions->paymentFailed($payment, "Paid KES {$paid}, expected KES {$payment->amount}.", ['payload' => $raw]);
            } else {
                $subscriptions->paymentSucceeded($payment, [
                    'receipt_number' => $meta['MpesaReceiptNumber'] ?? null,
                    'payload' => $raw,
                ]);
            }
        } else {
            $subscriptions->paymentFailed($payment, (string) ($callback['ResultDesc'] ?? 'Payment was not completed.'), ['payload' => $raw]);
        }

        return response()->json(['ResultCode' => 0, 'ResultDesc' => 'Accepted']);
    }
}
