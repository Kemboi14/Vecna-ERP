<?php

namespace Database\Factories\Modules\POS;

use Modules\POS\Models\Sale;
use Illuminate\Database\Eloquent\Factories\Factory;

class SaleFactory extends Factory
{
    protected $model = Sale::class;

    public function definition()
    {
        return [
            'invoice_no' => $this->faker->unique()->numerify('INV####'),
            'location_id' => $this->location_id ?? null,
            'branch_id' => $this->branch_id ?? null,
            'customer_id' => $this->customer_id ?? null,
            'total_amount' => $this->faker->randomFloat(2, 100, 10000),
            'discount_amount' => $this->faker->randomFloat(2, 0, 500),
            'tax_amount' => $this->faker->randomFloat(2, 0, 500),
            'payable_amount' => $this->faker->randomFloat(2, 100, 10000),
            'payment_status' => $this->faker->randomElement(['paid', 'pending', 'failed']),
            'payment_method' => $this->faker->randomElement(['cash', 'card', 'mpesa']),
            'user_id' => $this->user_id ?? 1,
            'notes' => $this->faker->sentence(),
        ];
    }
}
