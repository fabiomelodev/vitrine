<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Nenhum teste fala com serviços de verdade (Asaas, push): toda chamada precisa de Http::fake().
        Http::preventStrayRequests();
    }
}
