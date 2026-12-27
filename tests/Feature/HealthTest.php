<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Redis;
use RuntimeException;
use Tests\TestCase;

class HealthTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_says_which_version_answers(): void
    {
        config(['myflow.release' => 'abc']);
        $this->get('/health')->assertOk()->assertExactJson(['status' => 'ok', 'release' => 'abc'])->assertCookieMissing(config('session.cookie'));
    }

    public function test_a_broken_queue_is_a_failure_without_details(): void
    {
        Redis::shouldReceive('connection')->andThrow(new RuntimeException('redis://secret'));
        $this->get('/health')->assertStatus(503)->assertJsonPath('status', 'error')->assertDontSee('secret');
    }

    public function test_a_broken_database_is_a_failure(): void
    {
        config(['database.connections.pgsql.host' => '127.0.0.1', 'database.connections.pgsql.port' => 1]);
        app('db')->purge();
        $response = $this->get('/health');
        config(['database.connections.pgsql.host' => env('DB_HOST'), 'database.connections.pgsql.port' => 5432]);
        app('db')->purge();
        $response->assertStatus(503);
    }
}
