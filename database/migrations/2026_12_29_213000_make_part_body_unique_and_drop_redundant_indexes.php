<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * The indexes made redundant by the primary key or by a longer index starting with the same columns.
     *
     * @var array<string, array<string, list<string>>>
     */
    private const array REDUNDANT_INDEXES = [
        'documents' => [
            'documents_document_category_id_foreign' => ['document_category_id'],
        ],
        'parts' => [
            'parts_filename_index' => ['filename'],
            'parts_vote_sort_index' => ['part_status'],
            'parts_id_status_idx' => ['id', 'part_status'],
            'parts_id_release_idx' => ['id', 'part_release_id'],
            'parts_id_status_covering_idx' => ['id', 'part_status', 'part_release_id', 'ready_for_admin'],
            'parts_id_base_idx' => ['id', 'base_part_id'],
        ],
        'parts_part_keywords' => [
            'parts_part_keywords_part_id_index' => ['part_id'],
        ],
        'related_parts' => [
            'related_parts_parent_id_index' => ['parent_id'],
            'related_parts_subpart_id_index' => ['subpart_id'],
        ],
        'user_part_notifications' => [
            'user_part_notifications_part_id_index' => ['part_id'],
            'user_part_notifications_user_id_index' => ['user_id'],
        ],
        'votes' => [
            'votes_part_id_index' => ['part_id'],
        ],
    ];

    /**
     * Gives each part at most one body, keeping the oldest as that is the one the body relation loads and updates.
     */
    public function up(): void
    {
        $keptIds = DB::table('part_bodies')
            ->select('part_id')
            ->selectRaw('MIN(id) as kept_id')
            ->groupBy('part_id')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('kept_id', 'part_id');
        foreach ($keptIds as $partId => $keptId) {
            DB::table('part_bodies')->where('part_id', $partId)->where('id', '<>', $keptId)->delete();
        }

        // The foreign key needs an index on part_id at all times, so the unique index is added first
        Schema::table('part_bodies', function (Blueprint $table) {
            $table->unique('part_id');
        });
        Schema::table('part_bodies', function (Blueprint $table) {
            $table->dropIndex('part_bodies_part_id_foreign');
        });

        foreach (self::REDUNDANT_INDEXES as $tableName => $indexes) {
            Schema::table($tableName, function (Blueprint $table) use ($indexes) {
                foreach (array_keys($indexes) as $name) {
                    $table->dropIndex($name);
                }
            });
        }
    }

    /**
     * Reverse the migrations. The deleted duplicate bodies are not restored.
     */
    public function down(): void
    {
        foreach (self::REDUNDANT_INDEXES as $tableName => $indexes) {
            Schema::table($tableName, function (Blueprint $table) use ($indexes) {
                foreach ($indexes as $name => $columns) {
                    $table->index($columns, $name);
                }
            });
        }

        Schema::table('part_bodies', function (Blueprint $table) {
            $table->index('part_id', 'part_bodies_part_id_foreign');
        });
        Schema::table('part_bodies', function (Blueprint $table) {
            $table->dropUnique(['part_id']);
        });
    }
};
