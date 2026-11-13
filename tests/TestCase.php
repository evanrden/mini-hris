<?php

namespace Tests;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Laravel\Fortify\Features;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Every test starts on a fixed working day (Tuesday 10 Nov 2026, 12:00), so the results
        // don't depend on the day the tests run: on a real Saturday nobody is absent or late.
        $this->travelTo(CarbonImmutable::parse('2026-11-10 12:00:00'));
    }

    protected function skipUnlessFortifyHas(string $feature, ?string $message = null): void
    {
        if (! Features::enabled($feature)) {
            $this->markTestSkipped($message ?? "Fortify feature [{$feature}] is not enabled.");
        }
    }
}
