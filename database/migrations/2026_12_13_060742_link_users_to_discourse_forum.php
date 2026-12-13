<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * forum_user_id held the user's MyBB uid. It now holds the Discourse user id; the MyBB uid is kept as
 * mybb_user_id until every user has been matched to their imported Discourse account.
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->renameColumn('forum_user_id', 'mybb_user_id');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->unsignedBigInteger('forum_user_id')->nullable()->unique()->after('remember_token');
            $table->string('forum_username')->nullable()->after('forum_user_id');
            $table->timestamp('forum_last_seen_at')->nullable()->after('forum_username');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['forum_user_id']);
            $table->dropColumn(['forum_user_id', 'forum_username', 'forum_last_seen_at']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->renameColumn('mybb_user_id', 'forum_user_id');
        });
    }
};
