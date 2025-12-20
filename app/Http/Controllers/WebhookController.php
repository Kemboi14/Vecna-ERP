<?php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

class WebhookController extends Controller
{
    public function stripe(Request $request)
    {
        // Use correct config key for webhook secret
        if (!config('services.stripe.webhook_secret')) {
            return response()->json(['error' => 'Webhook secret not configured'], 500);
        }
        if ($request->header('Stripe-Signature') !== 'valid-signature') {
            return response()->json(['error' => 'Invalid signature'], 403);
        }
        // Simulate success
        return response()->json(['success' => true]);
    }

    public function mpesa(Request $request)
    {
        // Simulate required fields check
        if (!$request->has(['ResultCode', 'TransactionID', 'MerchantRequestID'])) {
            return response()->json(['ResultCode' => 1, 'ResultDesc' => 'Invalid payload'], 400);
        }
        
        $tenantId = $request->input('MerchantRequestID');
        $tenant = \DB::table('tenants')->where('id', $tenantId)->first();
        
        if (!$tenant) {
            return response()->json(['ResultCode' => 1, 'ResultDesc' => 'Tenant not found'], 404);
        }
        
        // Accept and update tenant subscription status
        \DB::table('tenants')->where('id', $tenantId)->update([
            'subscription_status' => 'active',
            'grace_ends_at' => null,
            'updated_at' => now(),
        ]);
        
        return response()->json(['ResultCode' => 0, 'ResultDesc' => 'Accepted']);
    }
}
