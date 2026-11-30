<?php

namespace App\Models\Omr;

use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Staudenmeir\LaravelAdjacencyList\Eloquent\HasRecursiveRelationships;

#[Unguarded]
class Theme extends Model
{
    use HasRecursiveRelationships;

    /**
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

    /**
     * Full "Parent > Child" path of every theme, built in one recursive query.
     *
     * @return Collection<int, string>
     */
    public static function fullPaths(): Collection
    {
        return static::tree()->pluck('theme_path', 'id');
    }
}
