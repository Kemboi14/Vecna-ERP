<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\CRM\Models\PurchaseOrder;
use Modules\CRM\Models\Supplier;

class PurchaseOrderFactory extends Factory
{
    protected $model = PurchaseOrder::class;

    public function definition(): array
    {
        return [
            'order_number' => 'PO-' . $this->faker->numberBetween(1000, 9999),
            'supplier_id' => Supplier::factory(),
            'order_date' => now(),
            'expected_delivery_date' => now()->addDays(7),
            'status' => 'draft',
            'total_amount' => $this->faker->randomFloat(2, 1000, 50000),
            'tax_amount' => 0,
            'net_amount' => $this->faker->randomFloat(2, 1000, 50000),
            'created_by' => 1,
            'tenant_id' => 1,
        ];
    }
}
