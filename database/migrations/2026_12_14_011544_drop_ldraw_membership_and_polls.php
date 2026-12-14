<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * LDraw.org membership and member polls moved to the LDraw CMS. Drops the poll tables, the users who were only
 * LDraw members, and the permissions and roles that only served membership and polls; the pivot tables cascade,
 * so role and permission assignments go with them. Rolling back restores empty tables, permissions and roles,
 * not the dropped data or users.
 */
return new class () extends Migration {
    /** @var list<string> */
    protected array $permissions = ['ldraw.member.access', 'polls.manage', 'polls.vote'];

    /** @var list<string> */
    protected array $roles = ['LDraw Member', 'Membership Admin'];

    /**
     * Tables whose rows tie a user to library content. A member-only user with a row in any of them is kept.
     *
     * @var list<string>
     */
    protected array $userRecordTables = [
        'parts',
        'part_events',
        'part_histories',
        'omr_models',
        'part_release_runs',
        'document_revisions',
        'votes',
        'unknown_part_numbers',
    ];

    public function up(): void
    {
        Schema::dropIfExists('poll_votes');
        Schema::dropIfExists('poll_items');
        Schema::dropIfExists('polls');

        $this->deleteMemberOnlyUsers();

        DB::table('roles')->whereIn('name', $this->roles)->delete();
        DB::table('permissions')->whereIn('name', $this->permissions)->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * Deletes users whose only role is LDraw Member, who hold no direct permissions and own no library records.
     */
    protected function deleteMemberOnlyUsers(): void
    {
        $memberRoleId = DB::table('roles')->where('name', 'LDraw Member')->value('id');
        if (is_null($memberRoleId)) {
            return;
        }

        $userType = 'App\\Models\\User';
        $query = DB::table('users')
            ->whereExists(fn ($q) => $q->from('model_has_roles')
                ->whereColumn('model_id', 'users.id')
                ->where('model_type', $userType)
                ->where('role_id', $memberRoleId))
            ->whereNotExists(fn ($q) => $q->from('model_has_roles')
                ->whereColumn('model_id', 'users.id')
                ->where('model_type', $userType)
                ->where('role_id', '<>', $memberRoleId))
            ->whereNotExists(fn ($q) => $q->from('model_has_permissions')
                ->whereColumn('model_id', 'users.id')
                ->where('model_type', $userType));
        foreach ($this->userRecordTables as $table) {
            $query->whereNotExists(fn ($q) => $q->from($table)->whereColumn("{$table}.user_id", 'users.id'));
        }

        $query->delete();
    }

    public function down(): void
    {
        Schema::create('polls', function (Blueprint $table) {
            $table->id();
            $table->timestamps();
            $table->string('title');
            $table->dateTime('ends_on');
            $table->integer('choices_limit');
            $table->boolean('enabled')->default(false);
            $table->boolean('has_been_enabled')->default(false);
        });
        Schema::create('poll_items', function (Blueprint $table) {
            $table->id();
            $table->timestamps();
            $table->unsignedBigInteger('poll_id');
            $table->mediumText('item');
        });
        Schema::create('poll_votes', function (Blueprint $table) {
            $table->id();
            $table->timestamps();
            $table->unsignedBigInteger('poll_item_id');
            $table->unsignedBigInteger('user_id');
        });

        $now = now();
        foreach ($this->permissions as $name) {
            DB::table('permissions')->insertOrIgnore(['name' => $name, 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now]);
        }
        foreach ($this->roles as $name) {
            DB::table('roles')->insertOrIgnore(['name' => $name, 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now]);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
