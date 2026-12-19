<?php

namespace Tests\Feature;

use Tests\TestCase;

class ServerTimingTest extends TestCase
{
    public function test_adds_server_timing_header_when_enabled(): void
    {
        config(['app.perf_timing' => true]);

        $response = $this->get('/food-hall/menus');

        $response->assertOk();
        $header = (string) $response->headers->get('Server-Timing');
        $this->assertMatchesRegularExpression('/^app;dur=[\d.]+, db;dur=[\d.]+;desc="(\d+) queries"$/', $header);
        preg_match('/desc="(\d+) queries"/', $header, $match);
        $this->assertGreaterThan(0, (int) $match[1]);
    }

    public function test_no_header_when_disabled(): void
    {
        config(['app.perf_timing' => false]);

        $response = $this->get('/food-hall/menus');

        $response->assertOk();
        $this->assertFalse($response->headers->has('Server-Timing'));
    }
}
