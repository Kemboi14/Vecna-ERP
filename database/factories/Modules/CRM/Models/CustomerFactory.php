<?php

namespace Database\Factories\Modules\CRM\Models;

use Modules\CRM\Models\Customer;
use Illuminate\Database\Eloquent\Factories\Factory;

class CustomerFactory extends Factory
{
    protected $model = Customer::class;

    public function definition()
    {
        return [
            'customer_code' => $this->faker->unique()->bothify('CUST-####'),
            'company_name' => $this->faker->company,
            'contact_person' => $this->faker->name,
            'email' => $this->faker->unique()->safeEmail,
            'phone' => $this->faker->phoneNumber,
            'address' => $this->faker->address,
            'city' => $this->faker->city,
            'country' => $this->faker->country,
            'customer_type' => $this->faker->randomElement(['individual', 'business', 'government', 'ngo']),
            'status' => 'active',
            'is_active' => true,
            'created_by' => 1, // Default test user
            'tenant_id' => 1, // Default test tenant
        ];
    }
}
