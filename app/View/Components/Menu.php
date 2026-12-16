<?php

namespace App\View\Components;

use App\Services\Menu\Contracts\Navigable;
use App\Services\Menu\MenuRegistry;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\View\Component;

/**
 * @phpstan-type MenuNode array{label: string, link: ?string, activeRoutes: list<string>, active: bool, children: list<array<string, mixed>>}
 */
class Menu extends Component
{
    /** @var list<MenuNode> */
    public array $items;

    public function __construct(string $type, Request $request)
    {
        $items = $this->build(match ($type) {
            'tracker' => MenuRegistry::tracker(),
            'omr' => MenuRegistry::omr(),
            'admin' => MenuRegistry::admin(),
            'documentation' => MenuRegistry::documentation(),
            default => MenuRegistry::library(),
        });

        $this->items = $this->markActive($items, $this->activeLinks($this->leaves($items), $request));
    }

    /**
     * Turns registry entries into menu nodes, dropping hidden items and groups left without children.
     *
     * @param  array<int, Navigable|array{label: string, link?: string, children?: array<int, mixed>}>  $entries
     * @return list<MenuNode>
     */
    protected function build(array $entries): array
    {
        $nodes = [];
        foreach ($entries as $entry) {
            if ($entry instanceof Navigable) {
                if ($entry->visible()) {
                    $nodes[] = $this->node($entry->label(), $entry->route(), $entry->activeRoutes());
                }
                continue;
            }

            $children = $this->build($entry['children'] ?? []);
            if (isset($entry['children']) && $children === []) {
                continue;
            }
            $nodes[] = $this->node($entry['label'], $entry['link'] ?? null, [], $children);
        }

        return $nodes;
    }

    /**
     * @param  list<string>  $activeRoutes
     * @param  list<MenuNode>  $children
     * @return MenuNode
     */
    protected function node(string $label, ?string $link, array $activeRoutes, array $children = []): array
    {
        return [
            'label' => $label,
            'link' => $link,
            'activeRoutes' => $activeRoutes,
            'active' => false,
            'children' => $children,
        ];
    }

    /**
     * @param  list<MenuNode>  $nodes
     * @return list<MenuNode>
     */
    protected function leaves(array $nodes): array
    {
        $leaves = [];
        foreach ($nodes as $node) {
            array_push($leaves, ...($node['children'] === [] ? [$node] : $this->leaves($node['children'])));
        }

        return $leaves;
    }

    /**
     * Finds the links to mark active, trying from the most to the least specific match:
     * the same page and query, then the same page, then a page under the item.
     *
     * @param  list<MenuNode>  $leaves
     * @return list<string>
     */
    protected function activeLinks(array $leaves, Request $request): array
    {
        $matchers = [
            fn (array $leaf): bool => $this->linksTo($leaf['link'], $request, true),
            fn (array $leaf): bool => $this->linksTo($leaf['link'], $request, false),
            fn (array $leaf): bool => $leaf['activeRoutes'] !== [] && $request->routeIs(...$leaf['activeRoutes']),
        ];

        foreach ($matchers as $matcher) {
            $links = array_column(array_filter($leaves, $matcher), 'link');
            if ($links !== []) {
                return $links;
            }
        }

        return [];
    }

    /**
     * Whether the link points at the requested page, with the same query when $sameQuery,
     * otherwise only when the link has no query.
     */
    protected function linksTo(?string $link, Request $request, bool $sameQuery): bool
    {
        if ($link === null) {
            return false;
        }

        $url = parse_url($link);
        if (($url['host'] ?? $request->getHost()) !== $request->getHost()
            || trim($url['path'] ?? '', '/') !== trim($request->path(), '/')) {
            return false;
        }

        parse_str($url['query'] ?? '', $query);

        return $sameQuery ? $query == $request->query() : $query === [];
    }

    /**
     * @param  list<MenuNode>  $nodes
     * @param  list<string>  $activeLinks
     * @return list<MenuNode>
     */
    protected function markActive(array $nodes, array $activeLinks): array
    {
        foreach ($nodes as &$node) {
            $node['children'] = $this->markActive($node['children'], $activeLinks);
            $node['active'] = in_array($node['link'], $activeLinks, true)
                || in_array(true, array_column($node['children'], 'active'), true);
        }

        return $nodes;
    }

    public function shouldRender(): bool
    {
        return $this->items !== [];
    }

    public function render(): View
    {
        return view('components.menu.index');
    }
}
