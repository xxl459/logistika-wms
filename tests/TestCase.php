<?php

namespace Tests;

use Dotenv\Dotenv;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function createApplication(): Application
    {
        $app = parent::createApplication();
        $connection = $app['config']->get('database.default');
        $test = $app['config']->get('database.connections.wms_testing');
        $normal = $app['config']->get('database.connections.mariadb.database');
        $applicationEnvironment = is_file($app->environmentPath().'/.env')
            ? Dotenv::parse(file_get_contents($app->environmentPath().'/.env')) : [];
        $applicationDatabase = $applicationEnvironment['DB_DATABASE'] ?? $normal;
        $applicationUsername = $applicationEnvironment['DB_USERNAME'] ?? $app['config']->get('database.connections.mariadb.username');
        if (! empty($applicationEnvironment['DB_URL'])) {
            $applicationDatabase = ltrim((string) parse_url($applicationEnvironment['DB_URL'], PHP_URL_PATH), '/');
            $applicationUsername = parse_url($applicationEnvironment['DB_URL'], PHP_URL_USER);
        }
        if (! $app->environment('testing') || $app->configurationIsCached() || $connection !== 'wms_testing'
            || $test['driver'] !== 'mariadb' || ! str_ends_with($test['database'], '_test')
            || $test['database'] === $normal || $test['database'] === $applicationDatabase || empty($test['username'])
            || $test['username'] === $applicationUsername
            || $test['username'] === $app['config']->get('database.connections.mariadb.username')) {
            throw new RuntimeException('Tests require an uncached testing environment, a separate MariaDB database ending in _test, and a dedicated test database user.');
        }

        return $app;
    }
}
