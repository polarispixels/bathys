<?php

namespace Tests;

use Bathys\Ports\BookDescriber;
use Bathys\Ports\CoverLibrary;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use Tests\Doubles\FakeBookDescriber;
use Tests\Doubles\FakeCoverLibrary;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Tests never reach the network: a request with no fake throws.
        Http::preventStrayRequests();

        // The outside sources answer "nothing found" unless a test says otherwise.
        // Adapter tests build the real classes themselves.
        $this->app->instance(CoverLibrary::class, new FakeCoverLibrary);
        $this->app->instance(BookDescriber::class, new FakeBookDescriber);
    }
}
