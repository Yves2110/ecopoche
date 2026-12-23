<?php

namespace Tests\Feature;

use App\Models\Alerte;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AlertesTest extends TestCase
{
    use RefreshDatabase;

    public function test_alertes_page_loads(): void
    {
        $user = User::factory()->create(['is_active' => true]);

        $this->actingAs($user)->get(route('alertes.index'))->assertOk();
    }

    public function test_user_can_mark_own_alert_as_read(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $alerte = Alerte::create([
            'user_id' => $user->id,
            'type' => 'attention',
            'gravite' => 'warning',
            'message' => 'Test alerte',
        ]);

        $this->actingAs($user)
            ->post(route('alertes.lue', $alerte))
            ->assertRedirect();

        $this->assertNotNull($alerte->fresh()->lu_at);
    }

    public function test_user_cannot_mark_another_users_alert(): void
    {
        $user = User::factory()->create(['is_active' => true]);
        $other = User::factory()->create(['is_active' => true]);
        $alerte = Alerte::create([
            'user_id' => $other->id,
            'type' => 'attention',
            'gravite' => 'warning',
            'message' => 'Alerte autre',
        ]);

        $this->actingAs($user)
            ->post(route('alertes.lue', $alerte))
            ->assertForbidden();
    }
}
