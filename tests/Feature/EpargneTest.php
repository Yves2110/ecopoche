<?php

namespace Tests\Feature;

use App\Models\Budget;
use App\Models\ObjectifEpargne;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EpargneTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Budget $budget;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create(['is_active' => true]);
        $this->budget = Budget::factory()->create([
            'user_id' => $this->user->id,
            'mois' => now()->month,
            'annee' => now()->year,
        ]);
        $this->actingAs($this->user);
    }

    public function test_epargne_page_loads(): void
    {
        $this->get(route('epargne.index'))->assertStatus(200);
    }

    public function test_suivi_mensuel_can_be_updated(): void
    {
        $this->post(route('epargne.mensuel.update', $this->budget), [
            'objectif' => 50000,
            'reel' => 35000,
        ])->assertRedirect();

        $this->assertDatabaseHas('epargnes', [
            'budget_id' => $this->budget->id,
            'objectif' => 50000,
            'reel' => 35000,
            'deficit' => 15000,
        ]);
    }

    public function test_deficit_is_zero_when_reel_exceeds_objectif(): void
    {
        $this->post(route('epargne.mensuel.update', $this->budget), [
            'objectif' => 30000,
            'reel' => 40000,
        ])->assertRedirect();

        $this->assertDatabaseHas('epargnes', [
            'budget_id' => $this->budget->id,
            'deficit' => 0,
        ]);
    }

    public function test_objectif_can_be_created(): void
    {
        $this->post(route('epargne.objectifs.store'), [
            'nom' => 'Voyage',
            'montant_cible' => 500000,
            'date_debut' => now()->format('Y-m-d'),
            'icone' => 'flight',
            'couleur' => '#006c49',
        ])->assertRedirect();

        $this->assertDatabaseHas('objectifs_epargne', [
            'user_id' => $this->user->id,
            'nom' => 'Voyage',
            'montant_cible' => 500000,
        ]);
    }

    public function test_objectif_requires_nom_and_montant(): void
    {
        $this->post(route('epargne.objectifs.store'), [])
            ->assertSessionHasErrors(['nom', 'montant_cible']);
    }

    public function test_versement_increments_montant_actuel(): void
    {
        $objectif = ObjectifEpargne::factory()->create([
            'user_id' => $this->user->id,
            'montant_cible' => 200000,
            'montant_actuel' => 0,
            'atteint' => false,
        ]);

        $this->post(route('epargne.objectifs.verser', $objectif), ['montant' => 50000])
            ->assertRedirect();

        $this->assertDatabaseHas('objectifs_epargne', [
            'id' => $objectif->id,
            'montant_verse' => 50000,
            'montant_actuel' => 50000,
        ]);

        $this->get(route('epargne.index'))->assertOk();

        $this->assertDatabaseHas('objectifs_epargne', [
            'id' => $objectif->id,
            'montant_verse' => 50000,
            'montant_actuel' => 50000,
        ]);
    }

    public function test_versement_marks_atteint_when_cible_reached(): void
    {
        $objectif = ObjectifEpargne::factory()->create([
            'user_id' => $this->user->id,
            'montant_cible' => 100000,
            'montant_actuel' => 90000,
            'montant_verse' => 90000,
            'atteint' => false,
        ]);

        $this->post(route('epargne.objectifs.verser', $objectif), ['montant' => 10000])
            ->assertRedirect();

        $this->assertDatabaseHas('objectifs_epargne', [
            'id' => $objectif->id,
            'atteint' => 1,
        ]);
    }

    public function test_objectif_can_be_deleted(): void
    {
        $objectif = ObjectifEpargne::factory()->create([
            'user_id' => $this->user->id,
            'montant_cible' => 100000,
        ]);

        $this->delete(route('epargne.objectifs.destroy', $objectif))->assertRedirect();
        $this->assertDatabaseMissing('objectifs_epargne', ['id' => $objectif->id]);
    }

    public function test_other_user_cannot_delete_objectif(): void
    {
        $other = User::factory()->create(['is_active' => true]);
        $objectif = ObjectifEpargne::factory()->create([
            'user_id' => $this->user->id,
            'montant_cible' => 100000,
        ]);

        $this->actingAs($other)
            ->delete(route('epargne.objectifs.destroy', $objectif))
            ->assertStatus(403);
    }

    public function test_objectif_rate_10_percent_reduces_spendable_balance(): void
    {
        $this->user->update([
            'epargne_salaire_pct' => 10,
            'objectifs_salaire_pct' => 10,
        ]);
        $this->budget->update(['salaire_fixe' => 400000]);

        $this->post(route('epargne.objectifs.store'), [
            'nom' => 'Voyage',
            'montant_cible' => 500000,
            'date_debut' => now()->format('Y-m-d'),
            'objectifs_salaire_pct' => 10,
        ])->assertRedirect();

        $dashboard = $this->get(route('dashboard'))->assertOk();
        $this->assertEquals(40000, $dashboard->viewData('epargneSalaire'));
        $this->assertEquals(36000, $dashboard->viewData('prelevementObjectifs'));
        $this->assertEquals(324000, $dashboard->viewData('soldeDisponible'));

        $objectif = ObjectifEpargne::where('user_id', $this->user->id)->first();
        $this->assertEquals(76000, (float) $objectif->montant_actuel);
    }

    public function test_objectif_rate_above_20_is_rejected(): void
    {
        $this->post(route('epargne.objectifs.store'), [
            'nom' => 'Voyage',
            'montant_cible' => 500000,
            'date_debut' => now()->format('Y-m-d'),
            'objectifs_salaire_pct' => 25,
        ])->assertSessionHasErrors('objectifs_salaire_pct');
    }

    public function test_nearest_deadline_is_funded_first_then_overflow(): void
    {
        $this->user->update([
            'epargne_salaire_pct' => 0,
            'objectifs_salaire_pct' => 10,
        ]);
        $this->budget->update(['salaire_fixe' => 400000]);

        $proche = ObjectifEpargne::factory()->create([
            'user_id' => $this->user->id,
            'nom' => 'Proche',
            'montant_cible' => 10000,
            'montant_actuel' => 0,
            'montant_verse' => 0,
            'date_debut' => now()->startOfMonth()->format('Y-m-d'),
            'date_fin' => now()->addDays(10)->format('Y-m-d'),
            'atteint' => false,
        ]);
        $suivant = ObjectifEpargne::factory()->create([
            'user_id' => $this->user->id,
            'nom' => 'Suivant',
            'montant_cible' => 200000,
            'montant_actuel' => 0,
            'montant_verse' => 0,
            'date_debut' => now()->startOfMonth()->format('Y-m-d'),
            'date_fin' => now()->addMonths(3)->format('Y-m-d'),
            'atteint' => false,
        ]);
        $sansEcheance = ObjectifEpargne::factory()->create([
            'user_id' => $this->user->id,
            'nom' => 'Sans échéance',
            'montant_cible' => 200000,
            'montant_actuel' => 0,
            'montant_verse' => 0,
            'date_debut' => now()->startOfMonth()->format('Y-m-d'),
            'date_fin' => null,
            'atteint' => false,
        ]);

        $this->get(route('epargne.index'))->assertOk();

        $this->assertEquals(10000, (float) $proche->fresh()->montant_actuel);
        $this->assertEquals(30000, (float) $suivant->fresh()->montant_actuel);
        $this->assertEquals(0, (float) $sansEcheance->fresh()->montant_actuel);
        $this->assertTrue((bool) $proche->fresh()->atteint);
    }

    public function test_no_active_goal_means_no_objectif_deduction(): void
    {
        $this->user->update([
            'epargne_salaire_pct' => 10,
            'objectifs_salaire_pct' => 10,
        ]);
        $this->budget->update(['salaire_fixe' => 400000]);

        $dashboard = $this->get(route('dashboard'))->assertOk();
        $this->assertEquals(0, $dashboard->viewData('prelevementObjectifs'));
        $this->assertEquals(360000, $dashboard->viewData('soldeDisponible'));
    }

    public function test_manual_deposit_still_increments_montant_verse_with_allocation(): void
    {
        $this->user->update([
            'epargne_salaire_pct' => 0,
            'objectifs_salaire_pct' => 10,
        ]);
        $this->budget->update(['salaire_fixe' => 400000]);

        $objectif = ObjectifEpargne::factory()->create([
            'user_id' => $this->user->id,
            'montant_cible' => 200000,
            'montant_actuel' => 0,
            'montant_verse' => 0,
            'date_debut' => now()->startOfMonth()->format('Y-m-d'),
            'atteint' => false,
        ]);

        $this->post(route('epargne.objectifs.verser', $objectif), ['montant' => 50000])
            ->assertRedirect();

        $objectif->refresh();
        $this->assertEquals(50000, (float) $objectif->montant_verse);
        $this->assertEquals(90000, (float) $objectif->montant_actuel);
    }

    public function test_monthly_salary_savings_remain_deducted_separately(): void
    {
        $this->user->update([
            'epargne_salaire_pct' => 10,
            'objectifs_salaire_pct' => 10,
        ]);
        $this->budget->update(['salaire_fixe' => 400000]);

        $this->post(route('epargne.objectifs.store'), [
            'nom' => 'Urgences',
            'montant_cible' => 800000,
            'date_debut' => now()->format('Y-m-d'),
            'objectifs_salaire_pct' => 10,
        ])->assertRedirect();

        $revenus = $this->get(route('revenus.index'))->assertOk();
        $this->assertEquals(40000, $revenus->viewData('epargneSalaire'));
        $this->assertEquals(36000, $revenus->viewData('prelevementObjectifs'));
        $this->assertEquals(324000, $revenus->viewData('salaireDisponible'));
    }

    public function test_configured_monthly_savings_automatically_fill_goals(): void
    {
        $this->user->update([
            'epargne_salaire_pct' => 10,
            'objectifs_salaire_pct' => 0,
        ]);
        $this->budget->update(['salaire_fixe' => 400000]);

        $this->post(route('epargne.objectifs.store'), [
            'nom' => 'Urgences',
            'montant_cible' => 500000,
            'date_debut' => now()->format('Y-m-d'),
            'objectifs_salaire_pct' => 0,
        ])->assertRedirect();

        $objectif = ObjectifEpargne::where('user_id', $this->user->id)->first();
        $this->assertEquals(40000, (float) $objectif->montant_actuel);

        $dashboard = $this->get(route('dashboard'))->assertOk();
        $this->assertEquals(0, $dashboard->viewData('prelevementObjectifs'));
        $this->assertEquals(360000, $dashboard->viewData('soldeDisponible'));
    }

    public function test_bonus_reserve_automatically_fills_goals(): void
    {
        $this->user->update([
            'quota_taux' => 30,
            'epargne_salaire_pct' => 0,
            'objectifs_salaire_pct' => 0,
        ]);

        $this->post(route('revenus.store'), [
            'mois' => now()->month,
            'annee' => now()->year,
            'type' => 'bonus',
            'montant_brut' => 100000,
            'description' => 'Prime',
            'date' => now()->format('Y-m-d'),
        ])->assertRedirect();

        $this->post(route('epargne.objectifs.store'), [
            'nom' => 'Projet',
            'montant_cible' => 500000,
            'date_debut' => now()->format('Y-m-d'),
            'objectifs_salaire_pct' => 0,
        ])->assertRedirect();

        $objectif = ObjectifEpargne::where('user_id', $this->user->id)->first();
        $this->assertEquals(70000, (float) $objectif->montant_actuel);
    }
}
