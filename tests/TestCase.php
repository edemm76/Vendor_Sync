<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    public function createApplication()
    {
        $app = parent::createApplication();

        $connection = $app['db']->connection();
        if ($connection->getDriverName() !== 'mysql'
            || $connection->getDatabaseName() !== 'vendorsync_testing') {
            throw new \RuntimeException('Tests require the dedicated vendorsync_testing MySQL database. Run php artisan config:clear first.');
        }

        return $app;
    }
}
