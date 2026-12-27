<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HealthApiTest extends TestCase
{
    public function test_health_reports_ok_when_dependencies_answer(): void
    {
        $this->getJson('/api/health')->assertOk()
            ->assertExactJson(['status' => 'ok', 'checks' => ['database' => true, 'cache' => true]]);
    }

    public function test_health_returns_503_without_error_details_when_the_database_is_down(): void
    {
        DB::shouldReceive('select')->andThrow(new \RuntimeException('secret host name'));

        $response = $this->getJson('/api/health')->assertStatus(503)->assertJsonPath('checks.database', false);
        $this->assertStringNotContainsString('secret host name', $response->getContent());
    }
}
