<?php

namespace App\Services\Markdown\Extensions\ColourTable;

use App\Services\LDConfig\ColourLookup;
use League\CommonMark\Node\Node;
use League\CommonMark\Renderer\ChildNodeRendererInterface;
use League\CommonMark\Renderer\NodeRendererInterface;
use League\CommonMark\Util\HtmlElement;
use League\Config\ConfigurationAwareInterface;
use League\Config\ConfigurationInterface;

/**
 * Renders every colour as the parts of its LDConfig line, with the colour and edge values shown on their own colour.
 */
class ColourTableRenderer implements NodeRendererInterface, ConfigurationAwareInterface
{
    /**
     * Column headers, and whether each is kept on a single line.
     *
     * @var array<string, bool>
     */
    protected const array HEADERS = [
        '' => true,
        '0 !COLOUR' => true,
        'Name' => false,
        'CODE x' => true,
        'VALUE' => false,
        'v' => false,
        'EDGE' => false,
        'e' => false,
        '[ALPHA a]' => true,
        '[LUMINANCE l]' => true,
        '[MATERIAL]' => true,
    ];

    protected ConfigurationInterface $config;

    public function setConfiguration(ConfigurationInterface $configuration): void
    {
        $this->config = $configuration;
    }

    public function render(Node $node, ChildNodeRendererInterface $childRenderer): HtmlElement
    {
        ColourTable::assertInstanceOf($node);

        $headers = [];
        foreach (self::HEADERS as $header => $singleLine) {
            $headers[] = $this->cell('th', $header, $this->option('header_cell_class'), $singleLine);
        }

        $rows = array_map(
            fn (array $colour): HtmlElement => new HtmlElement('tr', [], [
                $this->image($colour),
                $this->cell('td', '0 !COLOUR', $this->option('cell_class'), true),
                $this->cell('td', $colour['name'], $this->option('cell_class')),
                $this->cell('td', "CODE {$colour['code']}", $this->option('cell_class'), true),
                $this->cell('td', 'VALUE', $this->option('cell_class')),
                $this->swatch($colour['value'], $colour['is_light']),
                $this->cell('td', 'EDGE', $this->option('cell_class')),
                $this->swatch($colour['edge'], $colour['edge_is_light']),
                $this->cell('td', is_null($colour['alpha']) ? '' : "ALPHA {$colour['alpha']}", $this->option('cell_class'), true),
                $this->cell('td', is_null($colour['luminance']) ? '' : "LUMINANCE {$colour['luminance']}", $this->option('cell_class'), true),
                $this->cell('td', $colour['material'] ?? '', $this->option('cell_class')),
            ]),
            array_values(app(ColourLookup::class)->definitions()),
        );

        return new HtmlElement('div', ['class' => $this->option('wrapper_class')], new HtmlElement(
            'table',
            ['class' => $this->option('html_class')],
            [
                new HtmlElement('thead', ['class' => $this->option('head_class')], new HtmlElement('tr', [], $headers)),
                new HtmlElement('tbody', ['class' => $this->option('body_class')], $rows),
            ],
        ));
    }

    /**
     * A cell showing a hex colour on that colour, with text that stays readable on it.
     */
    protected function swatch(string $hex, bool $isLight): HtmlElement
    {
        if (preg_match('/^#[0-9A-Fa-f]{6}$/', $hex) !== 1) {
            return $this->cell('td', $hex, $this->option('cell_class'));
        }

        $textClass = $this->option($isLight ? 'light_text_class' : 'dark_text_class');

        return $this->cell('td', $hex, "{$this->option('cell_class')} {$textClass}", false, "background: {$hex};");
    }

    /**
     * A cell showing the colour rendered on a brick, empty until the image is made.
     *
     * @param array{name: string, image: ?string} $colour
     */
    protected function image(array $colour): HtmlElement
    {
        $image = is_null($colour['image']) ? '' : new HtmlElement('img', [
            'src' => $colour['image'],
            'alt' => $colour['name'],
            'class' => $this->option('image_class'),
        ], '', true);

        return new HtmlElement('td', ['class' => $this->option('cell_class')], $image);
    }

    protected function cell(string $tag, string $text, string $class, bool $singleLine = false, ?string $style = null): HtmlElement
    {
        if ($singleLine) {
            $class .= " {$this->option('single_line_class')}";
        }

        $attributes = ['class' => trim($class)];
        if (!is_null($style)) {
            $attributes['style'] = $style;
        }

        return new HtmlElement($tag, $attributes, e($text));
    }

    protected function option(string $name): string
    {
        return $this->config->get("colour_table/{$name}");
    }
}
