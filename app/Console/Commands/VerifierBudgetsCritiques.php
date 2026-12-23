<?php

namespace App\Console\Commands;

use App\Mail\AlerteSoldeRouge;
use App\Models\Budget;
use App\Models\Revenu;
use App\Models\User;
use App\Services\BudgetPeriodService;
use App\Services\EpargneObjectifService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

class VerifierBudgetsCritiques extends Command
{
    protected $signature = 'ecopoche:verifier-budgets-critiques';

    protected $description = 'Envoie un email d\'alerte aux utilisateurs dont le budget est en zone critique (>= 90%)';

    public function handle(): void
    {
        $users = User::where('is_active', true)->where('notifs_email', true)->get();
        $count = 0;

        foreach ($users as $user) {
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

            // Seuil : solde négatif OU ratio >= 90%
            if ($solde >= 0 && $ratio < 0.90) {
                continue;
            }

            Mail::to($user->email)->send(new AlerteSoldeRouge(
                user: $user,
                budget: $budget,
                solde: $solde,
                ratio: $ratio,
                budgetTotal: $budgetTotal,
            ));

            $count++;
        }

        $this->info("Alertes critiques envoyées à {$count} utilisateur(s).");
    }
}
