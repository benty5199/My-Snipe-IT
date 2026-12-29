<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * BIZ-4: blocks "pure App users" from the business Web UI while keeping
 * every page the mobile OAuth / login flow needs fully working
 * (QUICK_SPEC class contract ~line 371: "只封锁纯 App 用户业务 Web，
 * 明确豁免 OAuth/登录/2FA/回跳，不影响管理员").
 *
 * A "pure App user" is judged by EFFECTIVE permissions, never by Group
 * name (QUICK_SPEC ~line 409): a user who holds `app.login` and holds
 * no effective permission outside the App-only set below. Everyone else
 * - admins, superusers, checkout holders, plain users, guests - passes
 * straight through untouched. The middleware lives in the `web` group
 * only, so API traffic (Passport bearer tokens of existing third-party
 * integrations) is never affected.
 */
class PureAppUserWebAccess
{
    /**
     * Permissions that describe an App-only operator rather than a Web
     * business/admin capability. Holding any effective permission that
     * is NOT in this set makes the user "not pure" and the block lifts:
     *   - app.login                the mobile entry permission itself
     *   - assets.view.requestable  ships with the `app用户` group template
     *   - assets.audit             盘点员 stays App-only (QUICK_SPEC ~line 405)
     *   - assets.create            草稿审核者 is an App-only operator too
     *   - self.api                 personal-token management is account-scope,
     *                              covered by the exempted /account pages
     *
     * @var array<int, string>
     */
    private const APP_ONLY_PERMISSIONS = [
        'app.login',
        'assets.view.requestable',
        'assets.audit',
        'assets.create',
        'self.api',
    ];

    /**
     * URI first segments the mobile login flow and the App-API contract
     * must keep working for a pure App user: the system-browser OAuth
     * authorize/consent pages, login, 2FA, password recovery, the
     * Socialite fallback, logout, and their own account pages
     * (QUICK_SPEC ~line 404 "仅 OAuth/认证必要页"; account/logout/recovery
     * stay usable per acceptance ~line 101).
     *
     * Matched against the FIRST path segment only, so `admin/...` pages
     * and business routes are never accidentally exempted by prefix.
     *
     * @var array<int, string>
     */
    private const EXEMPT_PATH_SEGMENTS = [
        'oauth',
        'login',
        'logout',
        'two-factor',
        'two-factor-enroll',
        'password',
        'google',
        'account',
        'apk',
    ];

    /**
     * Pass the request through unless it comes from a pure App user
     * hitting a business Web page.
     *
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || ! $this->isPureAppUser($user)) {
            return $next($request);
        }

        if (in_array((string) $request->segment(1), self::EXEMPT_PATH_SEGMENTS, true)) {
            return $next($request);
        }

        // A pure App user reached a business Web URL: tell them clearly that
        // this account is App-only and offer a one-click sign-out back to the
        // login page, instead of the bare 403 page that left them stranded.
        // The view extends layouts/basic itself (that layout renders
        // @yield('content'), not a $content variable).
        return response()->view('errors/pure-app-user', [], 403);
    }

    /**
     * Whether the user is a pure App user: holds app.login and no
     * effective permission outside the App-only set.
     */
    private function isPureAppUser(User $user): bool
    {
        if (! $user->hasAccess('app.login')) {
            return false;
        }

        foreach ($this->grantedPermissionKeys($user) as $permission) {
            if (! in_array($permission, self::APP_ONLY_PERMISSIONS, true)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Every permission key effectively GRANTED to the user (direct or
     * via any group, honoring individual -1 denials), resolved through
     * User::hasAccess() so the result matches what the rest of the
     * permission system would decide.
     *
     * @return array<int, string>
     */
    private function grantedPermissionKeys(User $user): array
    {
        $candidates = [];

        $ownPermissions = $user->decodePermissions();
        if (is_array($ownPermissions)) {
            foreach ($ownPermissions as $key => $value) {
                if ((int) $value === 1) {
                    $candidates[$key] = true;
                }
            }
        }

        foreach ($user->groups as $group) {
            $groupPermissions = $group->decodePermissions();
            if (! is_array($groupPermissions)) {
                continue;
            }
            foreach ($groupPermissions as $key => $value) {
                if ((int) $value === 1) {
                    $candidates[$key] = true;
                }
            }
        }

        $granted = [];
        foreach (array_keys($candidates) as $key) {
            if ($user->hasAccess($key)) {
                $granted[] = $key;
            }
        }

        return $granted;
    }
}
