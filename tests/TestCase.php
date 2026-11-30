<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Segurtasun-sarea: Http::fake()-k prestatu ez duen HTTP dei orok testa geldituko du.
        // Testetan ez da inoiz benetako Odoo-rik deitzen.
        Http::preventStrayRequests();
    }
}
