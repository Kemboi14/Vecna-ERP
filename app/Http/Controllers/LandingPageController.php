<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Modules\Core\Models\SubscriptionPlan;

class LandingPageController extends Controller
{
    /**
     * Display main landing page.
     */
    public function index()
    {
        $plans = \Modules\Core\Models\SubscriptionPlan::where('is_active', true)->get();
        return view('landing', compact('plans'));
    }

    /**
     * Display pricing page.
     */
    public function pricing()
    {
        return response()->json([
            'message' => 'Pricing page working!',
            'plans' => SubscriptionPlan::where('is_active', true)->get()
        ]);
    }

    /**
     * Display features page.
     */
    public function features()
    {
        return response()->json([
            'message' => 'Features page working!'
        ]);
    }
}
