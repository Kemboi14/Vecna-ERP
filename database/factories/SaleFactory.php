<?php

namespace Database\Factories;

use Modules\POS\Models\Sale;
use Illuminate\Database\Eloquent\Factories\Factory;

class SaleFactory extends Factory
{
    protected $model = Sale::class;

    public function definition()
    {
        return [
            'product_id' => $this->faker->numberBetween(1, 100),
            'quantity' => $this->faker->numberBetween(1, 10),
            'price' => $this->faker->randomFloat(2, 10, 1000),
            'total' => $this->faker->randomFloat(2, 10, 10000),
            'sale_date' => $this->faker->dateTimeThisYear(),
            // Add other Sale fields as needed
        ];
    }
}
