<?php

namespace App\Services\User;

use App\Enums\Permission;
use Spatie\Permission\Models\Permission as PermissionModel;
use Spatie\Permission\PermissionRegistrar;

/**
 * Creates every permission the Permission enum defines but the database lacks.
 * Permissions the enum no longer defines are only reported unless deletion is asked for: deleting one strips it
 * from every role and user, so an admin should first verify that nothing still needs it.
 */
class SyncPermissions
{
    public function __construct(
        protected PermissionRegistrar $registrar,
    ) {
    }

    /**
     * @return array{created: list<string>, deleted: list<string>, undefined: list<string>}
     */
    public function handle(bool $deleteUndefined = false): array
    {
        $this->registrar->forgetCachedPermissions();

        $defined = array_map(fn (Permission $permission): string => $permission->value, Permission::cases());
        $stored = PermissionModel::pluck('name')->all();

        $created = array_values(array_diff($defined, $stored));
        foreach ($created as $name) {
            PermissionModel::findOrCreate($name);
        }

        $undefined = array_values(array_diff($stored, $defined));
        $deleted = [];
        if ($deleteUndefined && $undefined !== []) {
            PermissionModel::whereIn('name', $undefined)->delete();
            [$deleted, $undefined] = [$undefined, []];
        }

        if ($created !== [] || $deleted !== []) {
            $this->registrar->forgetCachedPermissions();
        }

        return [
            'created' => $created,
            'deleted' => $deleted,
            'undefined' => $undefined,
        ];
    }
}
