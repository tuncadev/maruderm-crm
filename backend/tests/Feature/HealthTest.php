<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class HealthTest extends TestCase
{
    public function test_health_check_works_without_connecting_to_a_database(): void
    {
        DB::shouldReceive('connection')->never();

        $this->getJson('/api/v1/health')
            ->assertOk()
            ->assertExactJson(['status' => 'ok', 'service' => 'maruderm-crm']);
    }
}
