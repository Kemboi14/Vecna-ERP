<?php

namespace Database\Factories\Modules\Inventory\Models;

use Modules\Inventory\Models\Location;
use Illuminate\Database\Eloquent\Factories\Factory;

class LocationFactory extends Factory
{
    protected $model = Location::class;

    public function definition()
    {
        return [
            'name' => $this->faker->company . ' Location',
            'type' => $this->faker->randomElement(['shop', 'warehouse']),
            'address' => $this->faker->address,
            'is_active' => true,
        ];
    }
}
