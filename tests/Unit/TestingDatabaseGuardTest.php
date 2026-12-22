<?php

use Tests\TestCase;

test('allows sqlite in-memory with or without starter migration trait', function () {
    TestCase::assertSafeTestingDatabaseConfig('sqlite', null, ':memory:', false);
    TestCase::assertSafeTestingDatabaseConfig('sqlite', null, ':memory:', true);

    expect(true)->toBeTrue();
});

test('rejects mysql simpus operational database', function () {
    expect(fn () => TestCase::assertSafeTestingDatabaseConfig('mysql', '127.0.0.1', 'simpus', false))
        ->toThrow(RuntimeException::class, 'unverified database');
});

test('rejects mysql non-local host even with test suffix', function () {
    expect(fn () => TestCase::assertSafeTestingDatabaseConfig('mysql', '192.168.1.10', 'simpus_test', false))
        ->toThrow(RuntimeException::class, 'non-local host');
});

test('rejects mysql test database when starter migration trait is used', function () {
    expect(fn () => TestCase::assertSafeTestingDatabaseConfig('mysql', '127.0.0.1', 'simpus_test', true))
        ->toThrow(RuntimeException::class, 'forbidden on MySQL/MariaDB');
});

test('allows local mysql test database without starter migration trait', function () {
    TestCase::assertSafeTestingDatabaseConfig('mysql', '127.0.0.1', 'simpus_test', false);
    TestCase::assertSafeTestingDatabaseConfig('mysql', 'localhost', 'simpus_testing', false);

    expect(true)->toBeTrue();
});
