<?php

namespace Tests;

use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Fortify\Features;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->guardTestingDatabase();
    }

    protected function setUpTraits(): array
    {
        $uses = array_flip(class_uses_recursive(static::class));
        $usesStarterMigrationTrait = isset($uses[RefreshDatabase::class]) || isset($uses[DatabaseMigrations::class]);

        $this->guardTestingDatabase($usesStarterMigrationTrait);

        return parent::setUpTraits();
    }

    protected function guardTestingDatabase(bool $usesStarterMigrationTrait = false): void
    {
        $connection = (string) config('database.default');
        $config = (array) config("database.connections.{$connection}", []);

        $driver = (string) ($config['driver'] ?? $connection);
        $host = isset($config['host']) ? (string) $config['host'] : null;
        $database = isset($config['database']) ? (string) $config['database'] : null;

        self::assertSafeTestingDatabaseConfig($driver, $host, $database, $usesStarterMigrationTrait);
    }

    public static function assertSafeTestingDatabaseConfig(
        string $driver,
        ?string $host,
        ?string $database,
        bool $usesStarterMigrationTrait = false,
    ): void {
        if ($driver === 'sqlite') {
            if ($database === ':memory:') {
                return;
            }

            if ($usesStarterMigrationTrait) {
                throw new RuntimeException('Starter migration traits are only permitted on sqlite :memory: databases.');
            }

            return;
        }

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            if ($usesStarterMigrationTrait) {
                throw new RuntimeException('RefreshDatabase and DatabaseMigrations are forbidden on MySQL/MariaDB to protect shared schemas.');
            }

            $normalizedHost = strtolower(trim((string) $host));
            if (! in_array($normalizedHost, ['127.0.0.1', 'localhost'], true)) {
                throw new RuntimeException("Refusing MySQL/MariaDB tests against non-local host [{$normalizedHost}].");
            }

            $normalizedDb = strtolower(trim((string) $database));
            if (
                $normalizedDb === ''
                || $normalizedDb === 'simpus'
                || (! str_ends_with($normalizedDb, '_test') && ! str_ends_with($normalizedDb, '_testing'))
            ) {
                throw new RuntimeException("Refusing MySQL/MariaDB tests against unverified database [{$normalizedDb}]. Expected a *_test or *_testing database.");
            }
        }
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }
}
