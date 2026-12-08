<?php

use App\Models\Document\DocumentMaintainer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * Replaces the free text maintainer with a shared list. Existing names are imported with the
     * "Adminstrators" misspelling corrected and the Library Administrators merged into the Official
     * Parts Library Administrators; documents without one are marked unmaintained.
     */
    public function up(): void
    {
        Schema::create('document_maintainers', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
        });

        $fixedName = "REPLACE(TRIM(REPLACE(maintainer, 'Adminstrators', 'Administrators')), 'LDraw.org Library Administrators', 'LDraw.org Official Parts Library Administrators')";

        DB::table('document_maintainers')->insert(['name' => DocumentMaintainer::UNMAINTAINED]);
        foreach (['documents', 'document_revisions'] as $tableName) {
            DB::statement(
                "INSERT IGNORE INTO document_maintainers (name)
                SELECT DISTINCT {$fixedName} FROM {$tableName}
                WHERE maintainer IS NOT NULL AND TRIM(maintainer) <> ''"
            );

            Schema::table($tableName, function (Blueprint $table) {
                $table->foreignIdFor(DocumentMaintainer::class)->nullable()->after('type')->constrained();
            });

            DB::statement(
                "UPDATE {$tableName} JOIN document_maintainers ON document_maintainers.name = {$fixedName}
                SET {$tableName}.document_maintainer_id = document_maintainers.id"
            );
            DB::table($tableName)
                ->whereNull('document_maintainer_id')
                ->where('type', '<>', 'Link')
                ->update(['document_maintainer_id' => DB::table('document_maintainers')->where('name', DocumentMaintainer::UNMAINTAINED)->value('id')]);

            Schema::table($tableName, function (Blueprint $table) {
                $table->dropColumn('maintainer');
            });
        }
    }

    /**
     * Restores the free text column from the maintainer names.
     */
    public function down(): void
    {
        foreach (['documents', 'document_revisions'] as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->string('maintainer')->nullable()->after('type');
            });

            DB::statement(
                "UPDATE {$tableName} JOIN document_maintainers ON document_maintainers.id = {$tableName}.document_maintainer_id
                SET {$tableName}.maintainer = document_maintainers.name"
            );

            Schema::table($tableName, function (Blueprint $table) {
                $table->dropConstrainedForeignIdFor(DocumentMaintainer::class);
            });
        }

        Schema::dropIfExists('document_maintainers');
    }
};
