<?php

namespace Database\Factories\Modules\Core\Models;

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
            'plan_id' => null,
            'is_active' => true,
            'subscription_status' => 'active',
            'data' => [],
        ];
    }
}
