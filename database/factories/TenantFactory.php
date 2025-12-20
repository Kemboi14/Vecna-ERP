<?php

namespace Database\Factories;

use Modules\Core\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

class TenantFactory extends Factory
{
    protected $model = Tenant::class;

    public function definition()
    {
        return [
            'id' => $this->faker->uuid(),
            'name' => $this->faker->company(),
            'subscription_status' => 'active',
            'data' => [],
            // Add other Tenant fields as needed
        ];
    }
}
