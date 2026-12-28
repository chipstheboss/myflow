<?php

namespace Tests\Feature;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class BehindTheIngressTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Route::get('/seen', fn (Request $request) => [$request->ip(), url('/x')]);
    }

    public function test_our_web_server_says_who_the_visitor_is_and_that_https_was_used(): void
    {
        $this->from10('X-Forwarded-For', '203.0.113.7, 10.42.0.9')->assertExactJson(['203.0.113.7', 'https://localhost/x']);
    }

    public function test_a_visitor_cannot_choose_the_address_of_our_links(): void
    {
        $this->from10('X-Forwarded-Host', 'evil.example')->assertJsonPath('1', 'https://localhost/x');
        $this->from10('X-Forwarded-Port', '81')->assertJsonPath('1', 'https://localhost/x');
        $this->from10('X-Forwarded-Prefix', '/evil')->assertJsonPath('1', 'https://localhost/x');
    }

    public function test_nobody_else_is_believed(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])
            ->getJson('http://localhost/seen', ['X-Forwarded-For' => '198.51.100.1', 'X-Forwarded-Proto' => 'https'])
            ->assertExactJson(['203.0.113.7', 'http://localhost/x']);
    }

    private function from10(string $header, string $value)
    {
        return $this->withServerVariables(['REMOTE_ADDR' => '10.42.0.5'])->getJson('http://localhost/seen', ['X-Forwarded-Proto' => 'https', $header => $value]);
    }
}
