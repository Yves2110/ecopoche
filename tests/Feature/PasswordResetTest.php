<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_forgot_password_always_returns_generic_status(): void
    {
        Mail::fake();

        $this->post('/forgot-password', ['email' => 'inconnu@ecopoche.com'])
            ->assertRedirect()
            ->assertSessionHas('status');
    }

    public function test_reset_password_updates_hash_and_clears_must_change_flag(): void
    {
        $user = User::factory()->create([
            'email' => 'reset@ecopoche.com',
            'is_active' => true,
            'must_change_password' => true,
            'password' => 'ancien-mot-de-passe',
        ]);

        $token = 'reset-token-test-1234567890';
        DB::table('password_reset_tokens')->insert([
            'email' => $user->email,
            'token' => Hash::make($token),
            'created_at' => now(),
        ]);

        $this->post('/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'nouveau-mot-de-passe',
            'password_confirmation' => 'nouveau-mot-de-passe',
        ])->assertRedirect(route('login'));

        $user->refresh();
        $this->assertTrue(Hash::check('nouveau-mot-de-passe', $user->password));
        $this->assertFalse((bool) $user->must_change_password);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $user->email]);
    }
}
