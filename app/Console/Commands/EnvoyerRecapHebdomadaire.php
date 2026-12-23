<?php

namespace App\Console\Commands;

use App\Mail\RecapHebdomadaire;
use App\Models\Budget;
use App\Models\Revenu;
use App\Models\User;
use App\Services\BudgetPeriodService;
use App\Services\EpargneObjectifService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

class EnvoyerRecapHebdomadaire extends Command
{
    protected $signature = 'ecopoche:recap-hebdomadaire';

    protected $description = 'Envoie le récapitulatif budgétaire mensuel aux utilisateurs dont c\'est le jour choisi';

    public function handle(): void
    {
        $users = User::where('is_active', true)->where('notifs_email', true)->get();
        $count = 0;
        $jour = (int) now()->day;

        foreach ($users as $user) {
            if ((int) ($user->jour_bilan_email ?? 1) !== $jour) {
                continue;
            }

            $periode = BudgetPeriodService::resolvePeriode($user);
            $budget = Budget::where('user_id', $user->id)
                ->where('mois', $periode['mois'])
                ->where('annee', $periode['annee'])
                ->first();

            if (! $budget) {
                continue;
            }

            $revenus = $budget->revenus()->with('quotaLog')->get();
            $totalDepensable = Revenu::sumDepensable($revenus);
            $salaire = (float) $budget->salaire_fixe;
            $objectifsService = app(EpargneObjectifService::class);
            $epargneSalaire = $objectifsService->epargneSalaire($user, $budget);
            $prelevementObjectifs = $objectifsService->prelevementPourPeriode($user, (int) $budget->mois, (int) $budget->annee);
            $budgetTotal = $salaire - $epargneSalaire - $prelevementObjectifs + $totalDepensable;
            $totalDepenses = (float) $budget->depenses()->sum('montant');
            $solde = $budgetTotal - $totalDepenses;
            $ratio = $budgetTotal > 0 ? $totalDepenses / $budgetTotal : 0;

            $topCategories = $budget->depenses()
                ->with('categorie')
                ->get()
                ->groupBy('categorie_id')
                ->map(fn ($items) => [
                    'nom' => $items->first()->categorie?->nom ?? 'Autres',
                    'total' => (float) $items->sum('montant'),
                    'nb' => $items->count(),
                ])
                ->sortByDesc('total')
                ->take(5)
                ->values()
                ->toArray();

            Mail::to($user->email)->send(new RecapHebdomadaire(
                user: $user,
                budget: $budget,
                totalDepenses: $totalDepenses,
                budgetTotal: $budgetTotal,
                solde: $solde,
                ratio: $ratio,
                topCategories: $topCategories,
            ));

            $count++;
        }

        $this->info("Récapitulatif envoyé à {$count} utilisateur(s).");
    }
}
