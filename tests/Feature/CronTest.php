<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CronTest extends TestCase
{
    use RefreshDatabase;

    public function test_cron_rejects_missing_or_invalid_token(): void
    {
        config(['app.cron_token' => 'cron-secret-test']);

        $this->post('/cron')->assertForbidden();
        $this->withToken('wrong')->post('/cron')->assertForbidden();
        $this->get('/cron/cron-secret-test')->assertNotFound();
    }

    public function test_cron_accepts_bearer_token(): void
    {
        config(['app.cron_token' => 'cron-secret-test']);

        $this->withToken('cron-secret-test')
            ->post('/cron')
            ->assertOk()
            ->assertJson(['ok' => true]);
    }
}
