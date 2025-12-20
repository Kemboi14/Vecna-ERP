<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\CRM\Models\Customer;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\Modules\CRM\Models\Customer>
 */
class CustomerFactory extends Factory
{
    protected $model = Customer::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'customer_code' => 'CUST-' . $this->faker->numberBetween(1000, 9999),
            'company_name' => $this->faker->company,
            'contact_person' => $this->faker->name,
            'email' => $this->faker->unique()->safeEmail,
            'phone' => $this->faker->phoneNumber,
            'address' => $this->faker->address,
            'city' => $this->faker->city,
            'country' => $this->faker->country,
            'customer_type' => $this->faker->randomElement(['individual', 'business', 'government']),
            'status' => 'active',
            'is_active' => true,
            'created_by' => 1,
            'tenant_id' => 1,
        ];
    }
}
