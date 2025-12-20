<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\CRM\Models\Supplier;

class SupplierFactory extends Factory
{
    protected $model = Supplier::class;

    public function definition(): array
    {
        return [
            'supplier_code' => 'SUP-' . $this->faker->numberBetween(1000, 9999),
            'company_name' => $this->faker->company,
            'contact_person' => $this->faker->name,
            'email' => $this->faker->unique()->safeEmail,
            'phone' => $this->faker->phoneNumber,
            'supplier_type' => $this->faker->randomElement(['manufacturer', 'distributor', 'wholesaler']),
            'status' => 'active',
            'rating' => $this->faker->randomFloat(1, 1, 5),
            'created_by' => 1,
            'tenant_id' => 1,
        ];
    }
}
