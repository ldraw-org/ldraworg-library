<?php

namespace App\Services\Menu\Contracts;

interface Navigable
{
    public function label(): string;
    public function route(): string;
    public function visible(): bool;

    /**
     * Route names (wildcards allowed) of pages that belong under this item,
     * used to highlight it when no item links to the current page itself.
     *
     * @return list<string>
     */
    public function activeRoutes(): array;
}
