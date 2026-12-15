<?php

namespace Tests\Feature\System;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HttpsProxyTest extends TestCase
{
    use RefreshDatabase;

    public function test_forwarded_https_scheme_is_trusted(): void
    {
        $this->get('/', ['X-Forwarded-Proto' => 'https', 'X-Forwarded-Host' => 'hotel.example.com'])
            ->assertOk()
            ->assertSee('https://hotel.example.com', false);
    }
}
