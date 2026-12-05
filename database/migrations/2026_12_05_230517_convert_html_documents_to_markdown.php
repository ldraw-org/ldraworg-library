<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class () extends Migration {
    /**
     * The HTML document type was removed; Markdown passes inline HTML through, so any leftover HTML documents still render.
     */
    public function up(): void
    {
        DB::table('documents')->where('type', 'HTML')->update(['type' => 'Markdown']);
        DB::table('document_revisions')->where('type', 'HTML')->update(['type' => 'Markdown']);
    }

    /**
     * Converted documents cannot be told apart from Markdown ones, so this is not reversed.
     */
    public function down(): void
    {
    }
};
