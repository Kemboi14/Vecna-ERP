<?php

namespace Modules\POS\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\POS\Services\MpesaStkService;

/**
 * Public endpoint Safaricom calls with STK Push results (tenant domain, no session/CSRF).
 */
class MpesaCallbackController extends Controller
{
    public function __invoke(Request $request, string $token, MpesaStkService $stk): JsonResponse
    {
        if (! $stk->verifyToken($token)) {
            return response()->json(['ResultCode' => 1, 'ResultDesc' => 'Rejected'], 403);
        }

        $stk->handleCallback($request->json()->all());

        return response()->json(['ResultCode' => 0, 'ResultDesc' => 'Accepted']);
    }
}
