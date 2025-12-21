<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\MpesaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class MpesaCallbackController extends Controller
{
    protected $mpesaService;

    public function __construct(MpesaService $mpesaService)
    {
        $this->mpesaService = $mpesaService;
    }

    /**
     * Handle M-Pesa STK Push callback
     */
    public function callback(Request $request)
    {
        // Log the full callback for debugging
        Log::info('M-Pesa Callback Received', $request->all());

        try {
            $callbackData = $request->all();
            
            $this->mpesaService->handleCallback($callbackData);

            return response()->json([
                'ResultCode' => 0,
                'ResultDesc' => 'Success',
            ]);

        } catch (\Exception $e) {
            Log::error('M-Pesa Callback Error', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'ResultCode' => 1,
                'ResultDesc' => 'Failed',
            ]);
        }
    }
}
