<?php

namespace Modules\CRM\Providers;

use Illuminate\Support\ServiceProvider;
use Modules\CRM\Services\CRMService;

class CRMServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(CRMService::class);
    }

    public function boot(): void
    {
        //
    }
}
