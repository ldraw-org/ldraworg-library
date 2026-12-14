<?php

namespace Database\Factories;

use App\Models\AltEdgeOverride;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AltEdgeOverride>
 */
class AltEdgeOverrideFactory extends Factory
{
    /**
     * Codes from 50000 up, clear of the exceptions the migration adds.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => $this->faker->unique()->numberBetween(50000, 59999),
            'edge' => strtoupper($this->faker->hexColor()),
            'value' => strtoupper($this->faker->hexColor()),
            'reason' => $this->faker->sentence(),
            'user_id' => User::factory(),
        ];
    }
}
