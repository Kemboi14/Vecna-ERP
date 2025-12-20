<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\CRM\Models\Lead;

class LeadFactory extends Factory
{
    protected $model = Lead::class;

    public function definition(): array
    {
        return [
            'lead_number' => 'LEAD-' . $this->faker->numberBetween(1000, 9999),
            'first_name' => $this->faker->firstName,
            'last_name' => $this->faker->lastName,
            'company_name' => $this->faker->company,
            'email' => $this->faker->unique()->safeEmail,
            'phone' => $this->faker->phoneNumber,
            'source' => $this->faker->randomElement(['website', 'referral', 'social_media', 'cold_call']),
            'status' => 'new',
            'estimated_value' => $this->faker->randomFloat(2, 1000, 100000),
            'created_by' => 1,
            'tenant_id' => 1,
        ];
    }
}
