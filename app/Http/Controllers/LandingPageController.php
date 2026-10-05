<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use Modules\Core\Models\SubscriptionPlan;

class LandingPageController extends Controller
{
    public function index(): View
    {
        return view('landing', [
            'plans' => SubscriptionPlan::query()->active()->ordered()->get(),
        ]);
    }

    public function pricing(): RedirectResponse
    {
        return redirect()->to(url('/') . '#pricing');
    }

    public function features(): RedirectResponse
    {
        return redirect()->to(url('/') . '#features');
    }
}
