<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * Widens document content from TEXT (64 KB) to MEDIUMTEXT (16 MB) so long imported
     * articles fit, in both the documents table and the revision snapshots that copy it.
     */
    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->mediumText('content')->change();
        });

        Schema::table('document_revisions', function (Blueprint $table) {
            $table->mediumText('content')->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->text('content')->change();
        });

        Schema::table('document_revisions', function (Blueprint $table) {
            $table->text('content')->change();
        });
    }
};
