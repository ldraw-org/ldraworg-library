<?php

namespace App\Services\Markdown\Extensions\CategoryList;

use App\Enums\PartCategory;
use League\CommonMark\Node\Node;
use League\CommonMark\Renderer\ChildNodeRendererInterface;
use League\CommonMark\Renderer\NodeRendererInterface;
use League\CommonMark\Util\HtmlElement;
use League\Config\ConfigurationAwareInterface;
use League\Config\ConfigurationInterface;

/**
 * Renders the part categories in the same order as categories.txt.
 */
class CategoryListRenderer implements NodeRendererInterface, ConfigurationAwareInterface
{
    protected ConfigurationInterface $config;

    public function setConfiguration(ConfigurationInterface $configuration): void
    {
        $this->config = $configuration;
    }

    public function render(Node $node, ChildNodeRendererInterface $childRenderer): HtmlElement
    {
        CategoryList::assertInstanceOf($node);

        $items = array_map(
            static fn (PartCategory $category): HtmlElement => new HtmlElement('li', [], e($category->value)),
            PartCategory::cases(),
        );

        return new HtmlElement('ul', ['class' => $this->config->get('category_list/html_class')], $items);
    }
}
