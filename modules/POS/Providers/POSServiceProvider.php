<?php

namespace Modules\POS\Providers;

use Illuminate\Support\ServiceProvider;
use Livewire\Livewire;
use Modules\POS\Http\Livewire\PosTerminal;
use Modules\POS\Services\CheckoutService;
use Modules\POS\Services\MpesaStkService;
use Modules\POS\Services\RefundService;
use Modules\POS\Services\ShiftService;
use Modules\POS\Services\VoidService;

class POSServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Depend on tenant-scoped services (Settings, Ledger): rebuilt per request/job/tenant.
        $this->app->scoped(ShiftService::class);
        $this->app->scoped(CheckoutService::class);
        $this->app->scoped(VoidService::class);
        $this->app->scoped(RefundService::class);
        $this->app->scoped(MpesaStkService::class);
    }

    public function boot(): void
    {
        $this->loadViewsFrom(__DIR__ . '/../resources/views', 'pos');
        $this->loadRoutesFrom(__DIR__ . '/../Routes/tenant.php');

        Livewire::component('pos-terminal', PosTerminal::class);
    }
}
