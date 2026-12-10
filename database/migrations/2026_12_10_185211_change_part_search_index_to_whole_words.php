<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * Indexes the part search text by whole words instead of two character ngrams: searches run 10-40 times
     * faster and no longer match inside words, e.g. brick in Rebrickable. Run lib:build-search-text afterwards.
     */
    public function up(): void
    {
        Schema::table('parts', function (Blueprint $table) {
            $table->dropFullText('part_search_fulltext');
        });

        Schema::table('parts', function (Blueprint $table) {
            $table->fullText('search_text', 'part_search_fulltext');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('parts', function (Blueprint $table) {
            $table->dropFullText('part_search_fulltext');
        });

        DB::statement('ALTER TABLE parts ADD FULLTEXT part_search_fulltext (search_text) WITH PARSER ngram');
    }
};
