<?php

namespace Tests\Feature\Middleware;

use App\Http\Kernel;
use App\Http\Middleware\PureAppUserWebAccess;
use App\Models\Group;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;
use Tests\TestCase;

/**
 * BIZ-4: PureAppUserWebAccess blocks "pure App users" from business Web
 * pages while keeping the mobile OAuth/login flow usable
 * (QUICK_SPEC class contract ~line 371, permission-control table ~line 404,
 * acceptance ~line 102).
 *
 * "Pure App user" judgment is permission-based, never Group-name-based
 * (QUICK_SPEC ~line 409): a user holds app.login and holds NO effective
 * permission outside the App-only set. Users with any web business
 * permission (view / checkout / create / superuser / admin group
 * membership) pass straight through, and so do guests and API traffic,
 * so existing third-party bearer tokens are untouched.
 */
class PureAppUserWebAccessTest extends TestCase
{
    /**
     * Create a user with the given effective permission JSON
     * (permissions is mass-assignment protected, hence forceFill).
     *
     * @param  array<string, int>  $permissions
     */
    private function userWithPermissions(array $permissions): User
    {
        $user = User::factory()->create();
        $user->forceFill(['permissions' => json_encode($permissions)])->save();

        return $user->fresh();
    }

    /**
     * Run the real middleware against a synthetic request resolved to
     * the given user (null = guest). The "next" closure echoes the
     * pass-through so blocked requests can be told apart from 403s
     * that would come from the authorize middleware further down.
     */
    private function runMiddleware(?User $user, string $uri): Response
    {
        $request = Request::create($uri, 'GET');
        $request->setUserResolver(fn () => $user);

        return (new PureAppUserWebAccess)->handle(
            $request,
            fn () => response('next', 200)
        );
    }

    public function test_pure_app_user_is_blocked_from_business_web(): void
    {
        $pureAppUser = $this->userWithPermissions([
            'app.login' => 1,
            'assets.view.requestable' => 1,
        ]);

        $this->actingAs($pureAppUser);
        $this->get(route('hardware.index'))->assertStatus(403);
    }

    public function test_pure_app_user_can_still_access_account_page(): void
    {
        $pureAppUser = $this->userWithPermissions([
            'app.login' => 1,
            'assets.view.requestable' => 1,
        ]);

        $this->actingAs($pureAppUser);
        $this->get(route('account'))->assertStatus(200);
    }

    public function test_pure_app_user_passes_oauth_and_auth_necessary_paths(): void
    {
        $pureAppUser = $this->userWithPermissions([
            'app.login' => 1,
            'assets.view.requestable' => 1,
        ]);

        // The Android OAuth flow: system browser -> login -> 2FA ->
        // consent screen (oauth/authorize) -> redirect back, plus the
        // account / logout / password-recovery entries that stay usable.
        foreach ([
            '/oauth/authorize',
            '/login',
            '/two-factor',
            '/two-factor-enroll',
            '/password/reset',
            '/logout',
            '/account',
        ] as $uri) {
            $response = $this->runMiddleware($pureAppUser, $uri);
            $this->assertSame(200, $response->getStatusCode(), "URI {$uri} should be exempt");
            $this->assertSame('next', $response->getContent(), "URI {$uri} should pass through");
        }
    }

    public function test_auditor_with_only_audit_and_app_login_is_blocked(): void
    {
        // QUICK_SPEC ~line 405: `app用户` + assets.audit keeps
        // "仅 OAuth/认证必要页" Web access, i.e. stays blocked.
        $auditor = $this->userWithPermissions([
            'app.login' => 1,
            'assets.audit' => 1,
        ]);

        $this->assertSame(403, $this->runMiddleware($auditor, '/hardware')->getStatusCode());
    }

    public function test_checkout_holder_with_app_login_is_not_blocked(): void
    {
        // QUICK_SPEC ~line 406: a Group holding some checkout permission
        // keeps "原有规则" Web access - the block must not touch them.
        $checkoutHolder = $this->userWithPermissions([
            'app.login' => 1,
            'accessories.checkout' => 1,
        ]);

        $response = $this->runMiddleware($checkoutHolder, '/hardware');

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('next', $response->getContent());
    }

    public function test_admin_with_app_login_is_not_blocked(): void
    {
        // QUICK_SPEC ~line 407: "兼管理组不被错误阻止" - a user holding
        // both app.login and a web business permission passes.
        $admin = $this->userWithPermissions([
            'app.login' => 1,
            'assets.view' => 1,
        ]);

        $this->actingAs($admin);
        $this->get(route('hardware.index'))->assertStatus(200);
    }

    public function test_superuser_with_app_login_is_not_blocked(): void
    {
        $superuser = $this->userWithPermissions([
            'app.login' => 1,
            'superuser' => 1,
        ]);

        $response = $this->runMiddleware($superuser, '/hardware');

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('next', $response->getContent());
    }

    public function test_user_without_app_login_is_not_blocked(): void
    {
        // No app.login -> the new rule simply does not apply.
        $plainUser = $this->userWithPermissions(['assets.view' => 1]);

        $response = $this->runMiddleware($plainUser, '/hardware');

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('next', $response->getContent());
    }

    public function test_guest_is_not_blocked(): void
    {
        // Unauthenticated visitors must reach the login page normally.
        $response = $this->runMiddleware(null, '/hardware');

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('next', $response->getContent());
    }

    public function test_group_granted_app_login_only_user_is_blocked(): void
    {
        // The pure-App judgment is by effective permissions, not by
        // Group name: a member of an `app用户`-shaped group with no
        // direct permissions is still blocked.
        $group = Group::factory()->create([
            'name' => 'BIZ4 app用户 '.uniqid(),
            'permissions' => json_encode([
                'app.login' => 1,
                'assets.view.requestable' => 1,
            ]),
        ]);

        $user = User::factory()->create();
        $user->groups()->attach($group);

        $this->assertSame(
            403,
            $this->runMiddleware($user->fresh(), '/hardware')->getStatusCode()
        );
    }

    public function test_group_business_permission_unblocks_app_member(): void
    {
        // Group-granted business permission is an effective permission:
        // the member passes, so an "管理 Group + app用户" combo works.
        $group = Group::factory()->create([
            'name' => 'BIZ4 asset viewers '.uniqid(),
            'permissions' => json_encode(['assets.view' => 1]),
        ]);

        $user = User::factory()->create();
        $user->groups()->attach($group);
        $user->forceFill(['permissions' => json_encode(['app.login' => 1])])->save();

        $response = $this->runMiddleware($user->fresh(), '/hardware');

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('next', $response->getContent());
    }

    public function test_app_login_gate_resolves_from_user_permissions(): void
    {
        // BIZ-4 also registers the app.login Gate so future App API
        // routes can use `authorize:app.login` / @can like every other
        // permission. It must not change behavior for anyone else.
        $pureAppUser = $this->userWithPermissions(['app.login' => 1]);
        $plainUser = $this->userWithPermissions(['assets.view' => 1]);
        $superuser = $this->userWithPermissions(['superuser' => 1]);

        $this->assertTrue(Gate::forUser($pureAppUser)->allows('app.login'));
        $this->assertFalse(Gate::forUser($plainUser)->allows('app.login'));
        $this->assertTrue(Gate::forUser($superuser)->allows('app.login'));
    }

    public function test_middleware_only_runs_on_the_web_group(): void
    {
        // "既有第三方 Token 不受新规则误伤": the block lives in the web
        // middleware group only. The api group (Passport bearer tokens,
        // third-party integrations) must not contain it.
        $groups = app(Kernel::class)->getMiddlewareGroups();

        $this->assertContains(PureAppUserWebAccess::class, $groups['web']);
        $this->assertNotContains(PureAppUserWebAccess::class, $groups['api']);
    }
}
