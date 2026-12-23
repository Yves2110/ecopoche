<?php

namespace Tests\Feature;

use App\Mail\RecapHebdomadaire;
use App\Models\Budget;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class RecapCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_recap_is_sent_only_on_chosen_day(): void
    {
        Mail::fake();
        Carbon::setTestNow('2026-06-05 08:00:00');

        $user = User::factory()->create([
            'is_active' => true,
            'notifs_email' => true,
            'jour_bilan_email' => 5,
        ]);
        Budget::factory()->create([
            'user_id' => $user->id,
            'mois' => 6,
            'annee' => 2026,
            'salaire_fixe' => 200000,
        ]);

        $skipped = User::factory()->create([
            'is_active' => true,
            'notifs_email' => true,
            'jour_bilan_email' => 12,
        ]);
        Budget::factory()->create([
            'user_id' => $skipped->id,
            'mois' => 6,
            'annee' => 2026,
            'salaire_fixe' => 150000,
        ]);

        $this->artisan('ecopoche:recap-hebdomadaire')->assertSuccessful();

        Mail::assertQueued(RecapHebdomadaire::class, fn (RecapHebdomadaire $mail) => $mail->user->is($user));
        Mail::assertNotQueued(RecapHebdomadaire::class, fn (RecapHebdomadaire $mail) => $mail->user->is($skipped));
    }
}
