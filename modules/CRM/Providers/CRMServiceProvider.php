<?php

namespace Modules\CRM\Providers;

use Illuminate\Support\ServiceProvider;
use Modules\CRM\Services\CRMService;
use Illuminate\Database\Eloquent\Relations\Relation;

class CRMServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(CRMService::class, function ($app) {
            return new CRMService();
        });
    }

    public function boot(): void
    {
        Relation::morphMap([
            'customer' => 'Modules\CRM\Models\Customer',
            'lead' => 'Modules\CRM\Models\Lead',
            'supplier' => 'Modules\CRM\Models\Supplier',
            'purchase_order' => 'Modules\CRM\Models\PurchaseOrder',
            'delivery_tracking' => 'Modules\CRM\Models\DeliveryTracking',
            'supplier_catalog' => 'Modules\CRM\Models\SupplierCatalog',
        ]);

        $this->loadMigrationsFrom(__DIR__ . '/../Database/Migrations');
    }
}
