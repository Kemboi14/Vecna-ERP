<?php

namespace Modules\POS\Providers;

use Illuminate\Support\ServiceProvider;

class POSServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__ . '/../Database/Migrations');
        $this->loadViewsFrom(__DIR__ . '/../resources/views', 'pos');

        \Livewire\Livewire::component('pos-terminal', \Modules\POS\Http\Livewire\PosTerminal::class);
        \Modules\POS\Models\Sale::observe(\Modules\POS\Observers\SaleObserver::class);
    }
}
