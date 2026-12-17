<?php

namespace Tests;

use App\Http\Middleware\SecurityHeaders;
use App\Models\Asset;
use App\Models\Company;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;
use Tests\Support\AssertHasActionLogs;
use Tests\Support\AssertsAgainstSlackNotifications;
use Tests\Support\CanSkipTests;
use Tests\Support\CustomTestMacros;
use Tests\Support\InitializesSettings;
use Tests\Support\InteractsWithAuthentication;
use Tests\Support\SeedsShippedSyncAdapters;

abstract class TestCase extends BaseTestCase
{
    use AssertHasActionLogs;
    use AssertsAgainstSlackNotifications;
    use CanSkipTests;
    use CreatesApplication;
    use CustomTestMacros;
    use InitializesSettings;
    use InteractsWithAuthentication;
    use LazilyRefreshDatabase;
    use SeedsShippedSyncAdapters;

    private array $globallyDisabledMiddleware = [
        SecurityHeaders::class,
    ];

    protected function setUp(): void
    {
        $this->guardAgainstMissingEnv();

        parent::setUp();

        $this->registerCustomMacros();

        $this->withoutMiddleware($this->globallyDisabledMiddleware);

        $this->initializeSettings();
        $this->seedShippedSyncAdapters();

        // Flush the custom field filter map cache between tests so that
        // dynamically-created custom fields are always picked up fresh.
        Asset::flushCustomFieldFilterMap();

        // Per-request memoization keyed by user id leaks across tests because
        // RefreshDatabase rolls back the DB but not PHP static state. Auto-
        // increment may hand the same id to a different test's user with a
        // different pivot set.
        Company::flushCompanyIdsCache();

        // Sync-adapter instance cache is another static that would hold
        // rolled-back model references between tests otherwise.
        \App\Models\SyncAdapterConfig::flushInstanceCache();
    }

    // ...existing code...

    /**
     * 数据库护栏必须在 traits 初始化之前执行。
     *
     * LazilyRefreshDatabase 在 setUpTraits() 中执行 migrate:fresh，
     * 若此时连接的是生产库，会先清空数据再发现环境不对。
     */
    protected function setUpTraits()
    {
        $this->guardAgainstUnsafeDatabase();

        return parent::setUpTraits();
    }

    private function guardAgainstMissingEnv(): void
    {
        if (! file_exists(realpath(__DIR__.'/../').'/.env.testing')) {
            throw new RuntimeException(
                '.env.testing file does not exist. Aborting to avoid wiping your local database.'
            );
        }
    }

    /**
     * 只允许在 testing 环境、且数据库名以 _test 结尾时运行测试。
     *
     * 容器里 APP_ENV / DB_DATABASE 常被导出为真实环境变量，.env.testing 不会覆盖它们，
     * 一旦误连生产库，migrate:fresh 会直接清空线上数据。
     */
    private function guardAgainstUnsafeDatabase(): void
    {
        $environment = $this->app->environment();
        $database = (string) $this->app['db']->connection()->getDatabaseName();

        if ($environment !== 'testing' || ! str_ends_with($database, '_test')) {
            throw new RuntimeException(sprintf(
                'Refusing to run tests: APP_ENV=%s, database=%s. '
                .'Tests execute migrate:fresh and would destroy data outside a *_test database. '
                .'Run with APP_ENV=testing and DB_DATABASE=<name>_test.',
                $environment,
                $database,
            ));
        }
    }
}
