<?php

/**
 * PHPUnit 引导文件。
 *
 * 容器 / CI 常把 APP_ENV、DB_DATABASE 导出为真实环境变量，此时 .env.testing
 * 不会覆盖它们（Dotenv 为 immutable），phpunit.xml 的 <env> 也不保证能覆盖。
 * 一旦测试连上生产库，LazilyRefreshDatabase 的 migrate:fresh 会清空线上数据。
 *
 * 因此这里在应用启动前强制写死测试环境与测试库，作为第一道防线；
 * tests/TestCase.php 的 guardAgainstUnsafeDatabase() 是第二道防线。
 */
putenv('APP_ENV=testing');
$_ENV['APP_ENV'] = 'testing';
$_SERVER['APP_ENV'] = 'testing';

putenv('DB_DATABASE=snipeit_test');
$_ENV['DB_DATABASE'] = 'snipeit_test';
$_SERVER['DB_DATABASE'] = 'snipeit_test';

require __DIR__.'/../bootstrap/autoload.php';
