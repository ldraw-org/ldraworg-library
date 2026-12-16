<?php

namespace App\View\Components\Menu;

use App\Services\Menu\MenuRegistry;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

class Sections extends Component
{
    /** @var list<array{label: string, link: string, current: bool}> */
    public array $sections;

    public function __construct(string $type)
    {
        $current = MenuRegistry::section($type);

        $this->sections = array_map(fn ($section) => [
            'label' => $section->label(),
            'link' => $section->route(),
            'current' => $section === $current,
        ], MenuRegistry::sections());
    }

    public function render(): View
    {
        return view('components.menu.sections');
    }
}
