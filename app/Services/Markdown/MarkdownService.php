<?php

namespace App\Services\Markdown;

use App\Services\Markdown\Extensions\CategoryList\CategoryListExtension;
use App\Services\Markdown\Extensions\ColourTable\ColourTableExtension;
use Dom\HTMLDocument;
use Illuminate\Support\HtmlString;
use League\CommonMark\Extension\CommonMark\Node\Block\BlockQuote;
use League\CommonMark\Extension\CommonMark\Node\Block\FencedCode;
use League\CommonMark\Extension\CommonMark\Node\Block\Heading;
use League\CommonMark\Extension\CommonMark\Node\Block\IndentedCode;
use League\CommonMark\Extension\CommonMark\Node\Block\ListBlock;
use League\CommonMark\Extension\CommonMark\Node\Block\ListItem;
use League\CommonMark\Extension\CommonMark\Node\Block\ThematicBreak;
use League\CommonMark\Extension\CommonMark\Node\Inline\Code;
use League\CommonMark\Extension\CommonMark\Node\Inline\Emphasis;
use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Extension\CommonMark\Node\Inline\Strong;
use League\CommonMark\Extension\DefaultAttributes\DefaultAttributesExtension;
use League\CommonMark\Extension\ExtensionInterface;
use League\CommonMark\Extension\ExternalLink\ExternalLinkExtension;
use League\CommonMark\Extension\HeadingPermalink\HeadingPermalink;
use League\CommonMark\Extension\HeadingPermalink\HeadingPermalinkExtension;
use League\CommonMark\Extension\Table\Table;
use League\CommonMark\Extension\Table\TableCell;
use League\CommonMark\Extension\Table\TableSection;
use League\CommonMark\Extension\TableOfContents\Node\TableOfContents;
use League\CommonMark\Extension\TableOfContents\TableOfContentsExtension;
use League\CommonMark\GithubFlavoredMarkdownConverter;
use League\CommonMark\Node\Block\Document;
use League\CommonMark\Parser\MarkdownParser;
use League\CommonMark\Renderer\HtmlRenderer;
use League\HTMLToMarkdown\Converter\TableConverter;
use League\HTMLToMarkdown\HtmlConverter;
use Spatie\MediaLibrary\MediaCollections\Exceptions\FileNameNotAllowed;
use Spatie\MediaLibrary\MediaCollections\FileAdder;
use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

class MarkdownService
{
    /**
     * Prefix CommonMark puts on heading ids, so they cannot clash with ids in the page layout.
     */
    protected const string HEADING_ID_PREFIX = 'content';

    /**
     * Table classes shared by Markdown tables and the tables the custom tags render.
     */
    protected const string TABLE_CLASS = 'border border-gray-200 rounded-lg w-full';
    protected const string TABLE_HEAD_CLASS = 'border-b-2 border-b-black';
    protected const string TABLE_BODY_CLASS = 'divide-y';
    protected const string TABLE_CELL_CLASS = 'p-2';
    protected const string TABLE_HEADER_CELL_CLASS = 'p-2 bg-gray-200 font-bold';

    /**
     * @param array<string, string> $images Image URLs keyed by the file names the content may use in place of a URL
     * @param bool $absoluteUrls Whether root-relative link and image URLs become absolute, for HTML shown on another site
     */
    public function parse(string $content, bool $withToc = false, array $images = [], bool $absoluteUrls = false): MarkdownDocument
    {
        $environment = (new GithubFlavoredMarkdownConverter($this->getOptions()))->getEnvironment();
        foreach ($this->getExtensions($withToc) as $extension) {
            $environment->addExtension($extension);
        }

        $document = (new MarkdownParser($environment))->parse($content);
        $this->prefixHeadingAnchorLinks($document);
        $missingImages = $this->resolveImageFileNames($document, $images);
        if ($absoluteUrls) {
            $this->makeRootRelativeUrlsAbsolute($document);
        }
        $toc = $this->detachToc($document);

        $renderer = new HtmlRenderer($environment);

        $sanitizer = $this->sanitizer();

        return new MarkdownDocument(
            new HtmlString($sanitizer->sanitize(trim((string) $renderer->renderDocument($document)))),
            new HtmlString(is_null($toc) ? '' : $sanitizer->sanitize($renderer->renderNodes([$toc]))),
            $missingImages,
        );
    }

    /**
     * Filament's shared sanitizer drops every id, which the heading anchors need, so documents use their own.
     */
    protected function sanitizer(): HtmlSanitizer
    {
        return new HtmlSanitizer(
            (new HtmlSanitizerConfig())
                ->allowSafeElements()
                ->allowRelativeLinks()
                ->allowRelativeMedias()
                ->allowAttribute('id', 'a')
                ->allowAttribute('class', '*')
                ->allowAttribute('style', '*')
                ->allowAttribute('width', 'img')
                ->allowAttribute('height', 'img')
                ->withMaxInputLength(500000),
        );
    }

    /**
     * Points images written as a bare file name at the matching uploaded image.
     *
     * @param array<string, string> $images
     * @return array<int, string> the file names with no matching image
     */
    protected function resolveImageFileNames(Document $document, array $images): array
    {
        $missing = [];
        foreach ($document->iterator() as $node) {
            if (!$node instanceof Image) {
                continue;
            }

            $fileName = rawurldecode($node->getUrl());
            if ($fileName === '' || str_contains($fileName, '/') || !is_null(parse_url($fileName, PHP_URL_SCHEME))) {
                continue;
            }

            if (isset($images[$fileName])) {
                $node->setUrl($images[$fileName]);
            } else {
                $missing[] = $fileName;
            }
        }

        return array_values(array_unique($missing));
    }

    /**
     * Points root-relative links and images, such as /library/official/CAreadme.txt, at this site.
     */
    protected function makeRootRelativeUrlsAbsolute(Document $document): void
    {
        foreach ($document->iterator() as $node) {
            if (($node instanceof Link || $node instanceof Image)
                && str_starts_with($node->getUrl(), '/')
                && !str_starts_with($node->getUrl(), '//')
            ) {
                $node->setUrl(url($node->getUrl()));
            }
        }
    }

    /**
     * Whether the content has HTML block or wrapper tags, as pages copied from the old CMS do.
     */
    public function containsHtml(string $content): bool
    {
        return preg_match('/<\/?(?:p|div|h[1-6]|ul|ol|table|pre|blockquote|span|font)\b[^>]*>/i', $content) === 1;
    }

    /**
     * Converts HTML to Markdown, dropping layout wrappers and keeping tags Markdown has no syntax for.
     * Tables with merged cells cannot be written in Markdown, so they are kept as their original HTML.
     * Images from the old CMS are pointed at the PNG file name they are stored under once uploaded with the document.
     */
    public function convertHtml(string $html): string
    {
        $document = HTMLDocument::createFromString($html, LIBXML_NOERROR);
        foreach ($document->querySelectorAll('img[src]') as $image) {
            $fileName = $this->oldCmsImageFileName($image->getAttribute('src') ?? '');
            if (!is_null($fileName)) {
                $image->setAttribute('src', $fileName);
            }
        }

        $keptTables = [];
        foreach ($document->querySelectorAll('table') as $table) {
            if ($table->parentElement?->closest('table') !== null || is_null($table->querySelector('[colspan], [rowspan]'))) {
                continue;
            }

            $placeholder = 'keptTable' . bin2hex(random_bytes(8));
            $keptTables[$placeholder] = preg_replace('/\n\s*\n/', "\n", $document->saveHtml($table));
            $paragraph = $document->createElement('p');
            $paragraph->textContent = $placeholder;
            $table->replaceWith($paragraph);
        }

        $converter = new HtmlConverter([
            'header_style' => 'atx',
            'remove_nodes' => 'head script style',
        ]);
        $converter->getEnvironment()->addConverter(new UnwrapTagConverter());
        $converter->getEnvironment()->addConverter(new TableConverter());

        return strtr(trim($converter->convert($document->body?->innerHTML ?? '')), $keptTables);
    }

    /**
     * The PNG file name an old CMS image is stored under once uploaded, as MediaLibrary names it, or null for other images.
     */
    protected function oldCmsImageFileName(string $src): ?string
    {
        $url = parse_url($src);
        $host = strtolower($url['host'] ?? '');
        $scheme = strtolower($url['scheme'] ?? '');
        if (!in_array($host, ['', 'ldraw.org', 'www.ldraw.org'], true) || !in_array($scheme, ['', 'http', 'https'], true)) {
            return null;
        }

        $name = pathinfo(rawurldecode($url['path'] ?? ''), PATHINFO_FILENAME);
        if ($name === '') {
            return null;
        }

        $fileName = $name . '.png';

        try {
            return app(FileAdder::class)->defaultSanitizer($fileName);
        } catch (FileNameNotAllowed) {
            return null;
        }
    }

    /**
     * Points links written as `#heading-slug` at the prefixed heading id, leaving other fragments alone.
     */
    protected function prefixHeadingAnchorLinks(Document $document): void
    {
        $slugs = [];
        $links = [];
        foreach ($document->iterator() as $node) {
            if ($node instanceof HeadingPermalink) {
                $slugs[$node->getSlug()] = true;
            } elseif ($node instanceof Link && str_starts_with($node->getUrl(), '#')) {
                $links[] = $node;
            }
        }

        foreach ($links as $link) {
            $fragment = rawurldecode(substr($link->getUrl(), 1));
            if (isset($slugs[$fragment])) {
                $link->setUrl('#' . self::HEADING_ID_PREFIX . '-' . $fragment);
            }
        }
    }

    /**
     * Removes the generated table of contents from the document so it can be rendered on its own.
     */
    protected function detachToc(Document $document): ?TableOfContents
    {
        $toc = $document->firstChild();
        if (!$toc instanceof TableOfContents) {
            return null;
        }

        $toc->detach();
        foreach ($toc->iterator() as $node) {
            if ($node instanceof Link) {
                $node->data->set('attributes/class', 'underline decoration-dotted hover:decoration-solid');
            }
        }

        return $toc;
    }

    /**
     * @return array<int, ExtensionInterface>
     */
    protected function getExtensions(bool $withToc): array
    {
        $exts = [
            new ExternalLinkExtension(),
            new HeadingPermalinkExtension(),
            new DefaultAttributesExtension(),
            new CategoryListExtension(),
            new ColourTableExtension(),
        ];

        if ($withToc) {
            $exts[] = new TableOfContentsExtension();
        }

        return $exts;
    }

    /**
     * @return array<string, mixed>
     */
    protected function getOptions(): array
    {
        return [
            'default_attributes' => [
                Heading::class => [
                    'class' => static function (Heading $node) {
                        return 'py-2 font-bold ' . match ($node->getLevel()) {
                            1 => 'text-4xl',
                            2 => 'text-3xl',
                            3 => 'text-2xl',
                            4 => 'text-xl',
                            5 => 'text-lg',
                            6 => 'text-base',
                            default => ''
                        };
                    },
                ],
                BlockQuote::class => [
                    'class' => 'p-2 rounded-lg border-l-8 border-green-600 bg-gray-100',
                ],
                ThematicBreak::class => [
                    'class' => 'border border-gray-300 my-6 rounded',
                ],
                ListBlock::class => [
                    'class' => static function (ListBlock $node) {
                        return 'pl-6 ' . match ($node->getListData()->type) {
                            'bullet' => 'list-disc',
                            'ordered' => 'list-decimal',
                        };
                    }
                ],
                ListItem::class => [
                    'class' => '',
                ],
                FencedCode::class => [
                    'class' => 'whitespace-pre-wrap wrap-break-word font-mono',
                ],
                IndentedCode::class => [
                    'class' => 'whitespace-pre-wrap wrap-break-word font-mono',
                ],
                Table::class => [
                    'class' => self::TABLE_CLASS,
                ],
                TableSection::class => [
                    'class' => static fn (TableSection $node): string => $node->isHead() ? self::TABLE_HEAD_CLASS : self::TABLE_BODY_CLASS,
                ],
                TableCell::class => [
                    'class' => static function (TableCell $node): string {
                        if ($node->getType() === TableCell::TYPE_DATA) {
                            return self::TABLE_CELL_CLASS;
                        }

                        return self::TABLE_HEADER_CELL_CLASS . (is_null($node->getAlign()) ? ' text-left' : '');
                    },
                ],
                Image::class => [
                    'class' => 'max-w-full object-scale-down rounded',
                ],
                Code::class => [
                    'class' => 'whitespace-pre-wrap wrap-break-word font-mono',
                ],
                Emphasis::class => [
                    'class' => 'italic',
                ],
                Strong::class => [
                    'class' => 'font-bold',
                ],
                Link::class => [
                    'class' => 'text-sky-400 underline decoration-dotted hover:decoration-solid',
                ],
            ],
            'external_link' => [
                'internal_hosts' => parse_url(config('app.url'), PHP_URL_HOST),
                'open_in_new_window' => true,
                'html_class' => 'external-link',
                'nofollow' => '',
                'noopener' => 'external',
                'noreferrer' => 'external',
            ],
            'heading_permalink' => [
                'html_class' => 'heading-permalink',
                'id_prefix' => self::HEADING_ID_PREFIX,
                'fragment_prefix' => self::HEADING_ID_PREFIX,
                'insert' => 'before',
                'symbol' => '',
                'title' => "Permalink",
            ],
            'category_list' => [
                'html_class' => 'pl-6 list-disc columns-2 md:columns-4',
            ],
            'colour_table' => [
                'wrapper_class' => 'overflow-x-auto',
                'html_class' => self::TABLE_CLASS,
                'head_class' => self::TABLE_HEAD_CLASS,
                'body_class' => self::TABLE_BODY_CLASS,
                'header_cell_class' => self::TABLE_HEADER_CELL_CLASS . ' text-left',
                'cell_class' => self::TABLE_CELL_CLASS,
                'single_line_class' => 'whitespace-nowrap',
                'light_text_class' => 'text-gray-950',
                'dark_text_class' => 'text-gray-50',
                'image_class' => 'w-12 max-w-none',
            ],
            'table_of_contents' => [
                'position' => 'top',
                'normalize' => 'flat',
                'html_class' => 'mx-6 my-0 text-sm space-y-4',
            ],
        ];
    }
}
