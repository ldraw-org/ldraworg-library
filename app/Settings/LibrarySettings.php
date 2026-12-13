<?php

namespace App\Settings;

use App\Enums\DocumentType;
use App\Models\Document\Document;
use Spatie\LaravelSettings\Settings;

class LibrarySettings extends Settings
{
    public array $ldview_options = [];
    public array $default_render_views = [];

    public int $max_part_render_height = 300;
    public int $max_part_render_width = 300;

    public int $max_model_render_height = 1200;
    public int $max_model_render_width = 1200;

    public int $max_thumb_height = 75;
    public int $max_thumb_width = 35;

    public array $allowed_header_metas = [
        "Name:",
        "Author:",
        "!LDRAW_ORG",
        "!LICENSE",
        "!HELP",
        "BFC",
        "!CATEGORY",
        "!KEYWORDS",
        "!CMDLINE",
        "!HISTORY",
        "!PREVIEW",
    ];
    public array $allowed_body_metas = ['!TEXMAP', '!:', '//', 'BFC'];

    public string $default_part_license = 'CC_BY_4';
    public int $quick_search_limit = 7;

    public array $pattern_codes = [];

    public bool $tracker_locked = false;

    public ?int $join_document_id = null;

    /**
     * Forum groups that linked users holding any of the listed roles are added to: a list of
     * ['group' => forum group name, 'roles' => role names]. The shape is not declared as a var tag, because
     * spatie/laravel-settings parses property docblocks for casts and cannot read array shapes.
     */
    public array $forum_role_groups = [];

    /**
     * The document shown on the Join LDraw.org page, or null when none is set or it no longer exists.
     */
    public function joinDocument(): ?Document
    {
        return is_null($this->join_document_id)
            ? null
            : Document::where('type', DocumentType::Markdown)->find($this->join_document_id);
    }

    public static function group(): string
    {
        return 'library';
    }
}
