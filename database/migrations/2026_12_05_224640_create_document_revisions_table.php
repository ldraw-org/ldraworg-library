<?php

use App\Models\Document\Document;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('document_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignIdFor(Document::class)->constrained()->cascadeOnDelete();
            $table->foreignIdFor(User::class)->nullable()->constrained()->nullOnDelete();
            $table->string('title');
            $table->string('type');
            $table->string('maintainer')->nullable();
            $table->text('revision_history')->nullable();
            $table->text('content');
            $table->string('note')->nullable();
            $table->timestamp('created_at')->nullable();
        });

        DB::statement(
            "INSERT INTO document_revisions (document_id, title, type, maintainer, revision_history, content, note, created_at)
            SELECT id, title, type, maintainer, revision_history, content, 'History started', COALESCE(updated_at, created_at, NOW())
            FROM documents"
        );

        Schema::table('documents', function (Blueprint $table) {
            $table->dropColumn('rev_history');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->json('rev_history')->nullable();
        });

        Schema::dropIfExists('document_revisions');
    }
};
