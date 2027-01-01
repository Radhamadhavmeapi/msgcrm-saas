<?php

namespace Tests;

use App\Observers\UserSecurityObserver;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Fortify\Features;

abstract class TestCase extends BaseTestCase
{
    /**
     * Hard stop if tests would touch a real database (e.g. a cached production config).
     */
    protected function setUpTraits()
    {
        UserSecurityObserver::$quiet = true; // admin fixtures must not raise "new admin" alerts
        // Runs before RefreshDatabase migrates anything.
        $connection = config('database.default');
        $database = config("database.connections.{$connection}.database");

        if ($connection !== 'sqlite' || $database !== ':memory:') {
            fwrite(STDERR, "\nRefusing to run tests against database [{$connection}:{$database}]. Run `php artisan optimize:clear` first.\n");
            exit(1);
        }

        return parent::setUpTraits();
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }
}
