<?php

namespace Database\Factories\Modules\Inventory\Models;

use Modules\Inventory\Models\Branch;
use Illuminate\Database\Eloquent\Factories\Factory;

class BranchFactory extends Factory
{
    protected $model = Branch::class;

    public function definition()
    {
        return [
            'name' => $this->faker->company . ' Branch',
            'code' => $this->faker->unique()->bothify('BR-####'),
            'is_active' => true,
        ];
    }
}
