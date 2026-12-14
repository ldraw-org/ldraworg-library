<?php

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

class LibrarySettings extends Settings
{
    public int $max_part_render_height = 300;
    public int $max_part_render_width = 300;

    public int $max_model_render_height = 1200;
    public int $max_model_render_width = 1200;

    public string $default_part_license = 'CC_BY_4';
    public int $quick_search_limit = 7;

    public bool $tracker_locked = false;

    /**
     * Forum groups that linked users holding any of the listed roles are added to: a list of
     * ['group' => forum group name, 'roles' => role names]. The shape is not declared as a var tag, because
     * spatie/laravel-settings parses property docblocks for casts and cannot read array shapes.
     */
    public array $forum_role_groups = [];

    public static function group(): string
    {
        return 'library';
    }
}
