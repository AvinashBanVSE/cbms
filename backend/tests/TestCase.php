<?php

namespace Tests;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function tearDown(): void
    {
        // A failed test must not carry a frozen clock into the next fixture.
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }
}
