<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    public function createApplication(): \Illuminate\Foundation\Application
    {
        $app = parent::createApplication();
        $connection = $app['config']->get('database.default');
        $database = (string) $app['config']->get("database.connections.{$connection}.database");
        if (! $app->environment('testing') || ! str_starts_with($database, 'soundfresh_test_')) {
            throw new \RuntimeException('Tests require APP_ENV=testing and an isolated soundfresh_test_* database.');
        }

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        \Illuminate\Support\Facades\Http::preventStrayRequests();
    }
}
