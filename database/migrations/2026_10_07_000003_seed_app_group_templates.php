<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * DB-3: idempotently seed the two permission group templates required for the
 * navigation-management and Android App features.
 *
 *  Group 1 - "系统管理员" (system administrator): full `superuser`.
 *  Group 2 - "app用户" (app user): can sign in to the App and see requestable assets;
 *             the four request types are gated by the existing `*.checkout` capabilities.
 *
 * Idempotency is app-level only: `permission_groups.name` has no unique index, so we
 * look up by name and never overwrite an existing group (including one the operator
 * created themselves). We never touch existing users or group memberships.
 *
 * On rollback we only delete groups this migration created, so we never destroy a
 * same-named group that pre-dated this migration or was modified afterwards.
 */
return new class extends Migration
{
    /**
     * The groups seeded by this migration, keyed by their display name.
     * 'permissions' follows the project's JSON permission format.
     *
     * @var array<string, array{permissions: array<string, int>}>
     */
    private const TEMPLATES = [
        '系统管理员' => [
            'permissions' => ['superuser' => 1],
        ],
        'app用户' => [
            'permissions' => ['app.login' => 1, 'assets.view.requestable' => 1],
        ],
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $now = now();

        foreach (self::TEMPLATES as $name => $template) {
            // Never overwrite a group that already exists under this name.
            if (DB::table('permission_groups')->where('name', $name)->exists()) {
                continue;
            }

            DB::table('permission_groups')->insert([
                'name' => $name,
                'permissions' => json_encode($template['permissions'], JSON_THROW_ON_ERROR),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    /**
     * Reverse the migrations.
     *
     * Only remove groups that still match exactly what this migration seeded and
     * have not been adopted by anyone (no members, no creator, untouched JSON).
     * This avoids dropping a same-named group the operator created or modified on
     * their own after the migration ran.
     */
    public function down(): void
    {
        foreach (self::TEMPLATES as $name => $template) {
            $group = DB::table('permission_groups')
                ->where('name', $name)
                ->whereNull('created_by')
                ->first();

            if ($group === null) {
                continue;
            }

            // Untouched group: permissions JSON must still equal our template and it
            // must not have any group members yet. If either changed, skip deletion.
            $matchesTemplate = $group->permissions !== null
                && count(json_decode($group->permissions, true)) === count($template['permissions'])
                && collect(json_decode($group->permissions, true))
                    ->every(fn ($value, $key) => ($template['permissions'][$key] ?? null) === $value);

            $hasMembers = DB::table('users_groups')->where('group_id', $group->id)->exists();

            if ($matchesTemplate && ! $hasMembers) {
                DB::table('permission_groups')->where('id', $group->id)->delete();
            }
        }
    }
};
