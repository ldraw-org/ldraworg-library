<?php

namespace App\Services\Markdown\Extensions\CategoryList;

use League\CommonMark\Environment\EnvironmentBuilderInterface;
use League\CommonMark\Extension\ConfigurableExtensionInterface;
use League\Config\ConfigurationBuilderInterface;
use Nette\Schema\Expect;

/**
 * Replaces a `{{ categories }}` line with the list of allowed part categories.
 */
class CategoryListExtension implements ConfigurableExtensionInterface
{
    public function configureSchema(ConfigurationBuilderInterface $builder): void
    {
        $builder->addSchema('category_list', Expect::structure([
            'html_class' => Expect::string()->default('category-list'),
        ]));
    }

    public function register(EnvironmentBuilderInterface $environment): void
    {
        $environment->addBlockStartParser(new CategoryListParser());
        $environment->addRenderer(CategoryList::class, new CategoryListRenderer());
    }
}
