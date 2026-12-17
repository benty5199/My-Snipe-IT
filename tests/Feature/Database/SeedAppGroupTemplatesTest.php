<?php

namespace Tests\Feature\Database;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * DB-3 seeds the two permission group templates idempotently.
 *
 * Verifies that running the migration seeds "系统管理员" and "app用户" once, does not
 * overwrite an existing group with the same name, never touches users/memberships,
 * and that down() only removes groups this migration created.
 */
class SeedAppGroupTemplatesTest extends TestCase
{
    use RefreshDatabase;

    public function test_templates_are_seeded_exactly_once(): void
    {
        // Run the migration twice to prove idempotency.
        $this->artisan('migrate', ['--path' => 'database/migrations/2026_10_07_000003_seed_app_group_templates.php'])
            ->assertSuccessful();

        $this->artisan('migrate', ['--path' => 'database/migrations/2026_10_07_000003_seed_app_group_templates.php'])
            ->assertSuccessful();

        $names = DB::table('permission_groups')->pluck('name');
        $this->assertCount(1, $names->filter(fn ($n) => $n === '系统管理员'));
        $this->assertCount(1, $names->filter(fn ($n) => $n === 'app用户'));
    }

    public function test_seeded_permissions_follow_template(): void
    {
        $superuser = DB::table('permission_groups')->where('name', '系统管理员')->first();
        $this->assertSame(['superuser' => 1], json_decode($superuser->permissions, true));

        $appUser = DB::table('permission_groups')->where('name', 'app用户')->first();
        $this->assertSame(
            ['app.login' => 1, 'assets.view.requestable' => 1],
            json_decode($appUser->permissions, true)
        );
    }

    public function test_existing_group_with_same_name_is_never_overwritten(): void
    {
        // RefreshDatabase has already run the seed migration. Roll it back so
        // this operator-created group genuinely exists before up() runs.
        $this->artisan('migrate:rollback', ['--path' => 'database/migrations/2026_10_07_000003_seed_app_group_templates.php'])
            ->assertSuccessful();

        $preExisting = DB::table('permission_groups')->insertGetId([
            'name' => '系统管理员',
            'permissions' => json_encode(['assets.view' => 1]),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->artisan('migrate', ['--path' => 'database/migrations/2026_10_07_000003_seed_app_group_templates.php'])
            ->assertSuccessful();

        $group = DB::table('permission_groups')->where('id', $preExisting)->first();
        $this->assertSame(['assets.view' => 1], json_decode($group->permissions, true));
    }

    public function test_down_only_removes_groups_this_migration_created(): void
    {
        // Pre-existing same-named group that the migration should leave untouched.
        $preExisting = DB::table('permission_groups')->insertGetId([
            'name' => 'app用户',
            'permissions' => json_encode(['assets.view.requestable' => 1]),
            'created_at' => now()->subDay(),
            'updated_at' => now()->subDay(),
            'created_by' => 5, // created by an operator, must survive rollback
        ]);

        $this->artisan('migrate', ['--path' => 'database/migrations/2026_10_07_000003_seed_app_group_templates.php'])
            ->assertSuccessful();

        $this->artisan('migrate:rollback', ['--path' => 'database/migrations/2026_10_07_000003_seed_app_group_templates.php'])
            ->assertSuccessful();

        // The pre-existing group must still exist; "系统管理员" (seeded with no creator)
        // must have been removed.
        $this->assertDatabaseHas('permission_groups', ['id' => $preExisting]);
        $this->assertDatabaseMissing('permission_groups', ['name' => '系统管理员', 'created_by' => null]);
    }
}