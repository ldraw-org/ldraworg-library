<?php

namespace App\Services\Markdown\Extensions\ColourTable;

use League\CommonMark\Environment\EnvironmentBuilderInterface;
use League\CommonMark\Extension\ConfigurableExtensionInterface;
use League\Config\ConfigurationBuilderInterface;
use Nette\Schema\Expect;

/**
 * Replaces a `{{ colours }}` line with a table of the LDConfig colour definitions.
 */
class ColourTableExtension implements ConfigurableExtensionInterface
{
    public function configureSchema(ConfigurationBuilderInterface $builder): void
    {
        $builder->addSchema('colour_table', Expect::structure([
            'wrapper_class' => Expect::string()->default(''),
            'html_class' => Expect::string()->default('colour-table'),
            'head_class' => Expect::string()->default(''),
            'body_class' => Expect::string()->default(''),
            'header_cell_class' => Expect::string()->default(''),
            'cell_class' => Expect::string()->default(''),
            'single_line_class' => Expect::string()->default(''),
            'light_text_class' => Expect::string()->default(''),
            'dark_text_class' => Expect::string()->default(''),
            'image_class' => Expect::string()->default(''),
        ]));
    }

    public function register(EnvironmentBuilderInterface $environment): void
    {
        $environment->addBlockStartParser(new ColourTableParser());
        $environment->addRenderer(ColourTable::class, new ColourTableRenderer());
    }
}
