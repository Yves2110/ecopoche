<?php

namespace Tests\Feature;

use App\Models\Budget;
use App\Models\Categorie;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class DepensesTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Budget $budget;

    private Categorie $categorie;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create(['is_active' => true]);
        $this->budget = Budget::factory()->create([
            'user_id' => $this->user->id,
            'mois' => now()->month,
            'annee' => now()->year,
        ]);
        $this->categorie = Categorie::factory()->create([
            'user_id' => $this->user->id,
            'nom' => 'Alimentation',
            'couleur' => '#22c55e',
            'plafond_mensuel' => 100000,
        ]);
        $this->actingAs($this->user);
    }

    public function test_depenses_can_be_searched(): void
    {
        $this->budget->depenses()->create([
            'categorie_id' => $this->categorie->id,
            'montant' => 4500,
            'date' => now(),
            'note' => 'Courses marche unique',
            'imprevue' => false,
        ]);
        $this->budget->depenses()->create([
            'categorie_id' => $this->categorie->id,
            'montant' => 1200,
            'date' => now(),
            'note' => 'Autre depense',
            'imprevue' => false,
        ]);

        $this->get(route('depenses.index', ['q' => 'marche unique']))
            ->assertOk()
            ->assertSee('Courses marche unique')
            ->assertDontSee('Autre depense');
    }

    public function test_depenses_page_loads(): void
    {
        $this->get(route('depenses.index'))->assertStatus(200);
    }

    public function test_can_create_depense(): void
    {
        $this->post(route('depenses.store'), [
            'mois' => now()->month,
            'annee' => now()->year,
            'categorie_id' => $this->categorie->id,
            'montant' => 25000,
            'date' => now()->format('Y-m-d'),
            'note' => 'Supermarché',
            'imprevue' => false,
        ])->assertRedirect();

        $this->assertDatabaseHas('depenses', [
            'budget_id' => $this->budget->id,
            'categorie_id' => $this->categorie->id,
            'montant' => 25000,
        ]);
    }

    public function test_depense_requires_montant_and_categorie(): void
    {
        $this->post(route('depenses.store'), [
            'date' => now()->format('Y-m-d'),
        ])->assertSessionHasErrors(['montant', 'categorie_id']);
    }

    public function test_depense_montant_must_be_positive(): void
    {
        $this->post(route('depenses.store'), [
            'categorie_id' => $this->categorie->id,
            'montant' => -500,
            'date' => now()->format('Y-m-d'),
        ])->assertSessionHasErrors('montant');
    }

    public function test_depense_can_be_deleted(): void
    {
        $depense = $this->budget->depenses()->create([
            'categorie_id' => $this->categorie->id,
            'montant' => 10000,
            'date' => now(),
            'imprevue' => false,
        ]);

        $this->delete(route('depenses.destroy', $depense))->assertRedirect();
        $this->assertDatabaseMissing('depenses', ['id' => $depense->id]);
    }

    public function test_depense_can_be_updated(): void
    {
        $depense = $this->budget->depenses()->create([
            'categorie_id' => $this->categorie->id,
            'montant' => 10000,
            'date' => now(),
            'imprevue' => false,
        ]);

        $this->put(route('depenses.update', $depense), [
            'categorie_id' => $this->categorie->id,
            'montant' => 15000,
            'date' => now()->format('Y-m-d'),
            'note' => 'Modifié',
            'imprevue' => true,
        ])->assertRedirect();

        $this->assertDatabaseHas('depenses', [
            'id' => $depense->id,
            'montant' => 15000,
            'note' => 'Modifié',
        ]);
    }

    public function test_other_user_cannot_update_depense(): void
    {
        $other = User::factory()->create(['is_active' => true]);
        $depense = $this->budget->depenses()->create([
            'categorie_id' => $this->categorie->id,
            'montant' => 10000,
            'date' => now(),
            'imprevue' => false,
        ]);

        $this->actingAs($other)
            ->put(route('depenses.update', $depense), [
                'categorie_id' => $this->categorie->id,
                'montant' => 99999,
                'date' => now()->format('Y-m-d'),
            ])
            ->assertStatus(403);
    }

    public function test_cannot_delete_depense_on_closed_period(): void
    {
        $prec = now()->subMonth();
        $budgetClos = Budget::factory()->create([
            'user_id' => $this->user->id,
            'mois' => $prec->month,
            'annee' => $prec->year,
        ]);
        $depense = $budgetClos->depenses()->create([
            'categorie_id' => $this->categorie->id,
            'montant' => 8000,
            'date' => $prec->copy()->startOfMonth(),
            'imprevue' => false,
        ]);

        $this->delete(route('depenses.destroy', $depense))
            ->assertRedirect()
            ->assertSessionHasErrors('date');

        $this->assertDatabaseHas('depenses', ['id' => $depense->id]);
    }

    public function test_other_user_cannot_delete_depense(): void
    {
        $other = User::factory()->create(['is_active' => true]);
        $depense = $this->budget->depenses()->create([
            'categorie_id' => $this->categorie->id,
            'montant' => 10000,
            'date' => now(),
            'imprevue' => false,
        ]);

        $this->actingAs($other)
            ->delete(route('depenses.destroy', $depense))
            ->assertStatus(403);
    }

    public function test_imprevues_depenses_are_grouped_under_imprevus_category(): void
    {
        $sante = Categorie::factory()->create([
            'user_id' => $this->user->id,
            'nom' => 'Santé',
            'couleur' => '#EF4444',
        ]);
        $imprevus = Categorie::factory()->create([
            'user_id' => $this->user->id,
            'nom' => 'Imprévus',
            'icone' => 'warning',
            'couleur' => '#EF4444',
        ]);

        $this->budget->depenses()->create([
            'categorie_id' => $sante->id,
            'montant' => 5500,
            'date' => now(),
            'imprevue' => true,
        ]);
        $this->budget->depenses()->create([
            'categorie_id' => $sante->id,
            'montant' => 1200,
            'date' => now(),
            'imprevue' => false,
        ]);

        $response = $this->get(route('depenses.index'));
        $response->assertStatus(200);

        $response->assertViewHas('parCategorie', function ($parCategorie) use ($sante) {
            $imprevusGroup = $parCategorie->first(fn ($g) => $g['categorie']?->nom === 'Imprévus');
            $santeGroup = $parCategorie->first(fn ($g) => $g['categorie']?->id === $sante->id);

            // Santé garde le total de ses deux dépenses ; Imprévus affiche le total global des imprévues
            return $imprevusGroup && $imprevusGroup['total'] === 5500
                && $santeGroup && $santeGroup['total'] === 6700;
        });
    }

    public function test_categorie_can_be_created(): void
    {
        $this->post(route('depenses.categories.store'), [
            'nom' => 'Transport',
            'couleur' => '#3b82f6',
            'plafond_mensuel' => 50000,
        ])->assertRedirect();

        $this->assertDatabaseHas('categories', [
            'user_id' => $this->user->id,
            'nom' => 'Transport',
        ]);
    }

    public function test_can_import_depenses_csv(): void
    {
        $date = now()->format('d/m/Y');
        $csv = "Date;Catégorie;Désignation;Montant (FCFA);Imprévue\r\n{$date};Alimentation;Marché;12000;Non\r\n";

        $file = UploadedFile::fake()->createWithContent('depenses.csv', $csv);

        $this->post(route('depenses.import.csv'), [
            'csv' => $file,
            'mois' => now()->month,
            'annee' => now()->year,
        ])->assertRedirect();

        $this->assertDatabaseHas('depenses', [
            'budget_id' => $this->budget->id,
            'montant' => 12000,
        ]);
    }
}
