<?php

namespace Database\Factories\Modules\Inventory\Models;

use Modules\Inventory\Models\Location;
use Illuminate\Database\Eloquent\Factories\Factory;

class LocationFactory extends Factory
{
    protected $model = Location::class;

    public function definition()
    {
        $name = $this->faker->company . ' Location';
        return [
            'name' => $name,
            'slug' => \Str::slug($name) . '-' . uniqid(),
            'type' => $this->faker->randomElement(['shop', 'warehouse']),
            'address' => $this->faker->address,
            'is_active' => true,
        ];
    }
}
