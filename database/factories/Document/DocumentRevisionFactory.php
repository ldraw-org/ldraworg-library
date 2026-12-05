<?php

namespace Database\Factories\Document;

use App\Enums\DocumentType;
use App\Models\Document\Document;
use App\Models\Document\DocumentRevision;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DocumentRevision>
 */
class DocumentRevisionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'document_id' => Document::factory(),
            'user_id' => null,
            'title' => fake()->words(5, true),
            'type' => DocumentType::Markdown->value,
            'maintainer' => fake()->name(),
            'revision_history' => fake()->sentences(asText: true),
            'content' => fake()->paragraph(),
            'note' => fake()->sentence(),
        ];
    }
}
