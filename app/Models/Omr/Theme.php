<?php

namespace App\Models\Omr;

use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Staudenmeir\LaravelAdjacencyList\Eloquent\HasRecursiveRelationships;

#[Unguarded]
class Theme extends Model
{
    use HasRecursiveRelationships;

    /**
     * Adds a "Parent > Child" theme_path to tree queries.
     *
     * @return list<array{name: string, column: string, separator: string}>
     */
    public function getCustomPaths(): array
    {
        return [
            [
                'name' => 'theme_path',
                'column' => 'name',
                'separator' => ' > ',
            ],
        ];
    }
}
