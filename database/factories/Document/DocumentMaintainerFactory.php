<?php

namespace Database\Factories\Document;

use App\Models\Document\DocumentMaintainer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DocumentMaintainer>
 */
class DocumentMaintainerFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->company(),
        ];
    }
}
