<?php

namespace App\Services;

use App\Models\Budget;
use App\Models\ObjectifEpargne;
use App\Models\Revenu;
use App\Models\User;
use Illuminate\Support\Collection;

class EpargneObjectifService
{
    public const DEFAULT_PCT = 10;

    public const MAX_PCT = 20;

    /** @var array<int, array<string, mixed>> */
    private array $cache = [];

    public function taux(User $user): int
    {
        $pct = (int) ($user->objectifs_salaire_pct ?? self::DEFAULT_PCT);

        return max(0, min(self::MAX_PCT, $pct));
    }

    public function epargneSalaire(User $user, Budget $budget): float
    {
        $salaire = (float) $budget->salaire_fixe;
        $pct = (int) ($user->epargne_salaire_pct ?? 0);

        return round($salaire * $pct / 100, 2);
    }

    public function salaireDepensable(User $user, Budget $budget): float
    {
        return max(0, (float) $budget->salaire_fixe - $this->epargneSalaire($user, $budget));
    }

    public function prelevementPourPeriode(User $user, int $mois, int $annee): float
    {
        $sim = $this->simulation($user);

        return (float) ($sim['prelevements'][$this->clePeriode($mois, $annee)] ?? 0);
    }

    public function partPourObjectif(User $user, int $objectifId, int $mois, int $annee): float
    {
        $sim = $this->simulation($user);

        return (float) ($sim['parts'][$objectifId][$this->clePeriode($mois, $annee)] ?? 0);
    }

    /**
     * Recalcule montant_actuel = allocation cumulée + versements manuels.
     *
     * @return array<string, mixed>
     */
    public function recalculer(User $user): array
    {
        unset($this->cache[$user->id]);
        $sim = $this->simulation($user);

        $objectifs = ObjectifEpargne::where('user_id', $user->id)->get();
        foreach ($objectifs as $objectif) {
            $alloue = (float) ($sim['allocations'][$objectif->id] ?? 0);
            $verse = (float) ($objectif->montant_verse ?? 0);
            $actuel = min((float) $objectif->montant_cible, $alloue + $verse);

            $objectif->update([
                'montant_actuel' => $actuel,
                'atteint' => $actuel >= (float) $objectif->montant_cible,
            ]);
        }

        return $sim;
    }

    /**
     * @return array{
     *     prelevements: array<string, float>,
     *     allocations: array<int, float>,
     *     parts: array<int, array<string, float>>
     * }
     */
    public function simulation(User $user): array
    {
        if (isset($this->cache[$user->id])) {
            return $this->cache[$user->id];
        }

        $objectifs = ObjectifEpargne::where('user_id', $user->id)->get();
        $budgets = Budget::where('user_id', $user->id)
            ->with(['revenus.quotaLog'])
            ->orderBy('annee')
            ->orderBy('mois')
            ->get();

        $allocations = [];
        $parts = [];
        $prelevements = [];

        foreach ($objectifs as $objectif) {
            $allocations[$objectif->id] = 0.0;
            $parts[$objectif->id] = [];
        }

        $taux = $this->taux($user);

        foreach ($budgets as $budget) {
            $cle = $this->clePeriode((int) $budget->mois, (int) $budget->annee);
            [$debut, $fin] = BudgetPeriodService::bornes($user, (int) $budget->mois, (int) $budget->annee);

            $eligibles = $objectifs
                ->filter(fn (ObjectifEpargne $objectif) => $this->couvrePeriode($objectif, $debut, $fin))
                ->filter(function (ObjectifEpargne $objectif) use ($allocations) {
                    $deja = $allocations[$objectif->id] + (float) ($objectif->montant_verse ?? 0);

                    return $deja < (float) $objectif->montant_cible;
                })
                ->sort(fn (ObjectifEpargne $a, ObjectifEpargne $b) => $this->comparerPriorite($a, $b))
                ->values();

            $epargneMensuelle = $this->epargneSalaire($user, $budget);
            $reserveBonus = (float) Revenu::sumReserve($budget->revenus);
            $prelevementTheorique = $taux > 0
                ? round($this->salaireDepensable($user, $budget) * $taux / 100, 2)
                : 0.0;

            if ($eligibles->isEmpty() || ($epargneMensuelle + $reserveBonus + $prelevementTheorique) <= 0) {
                $prelevements[$cle] = 0.0;

                continue;
            }

            $prelevements[$cle] = 0.0;

            // L'épargne mensuelle et la réserve bonus, déjà mises de côté, alimentent d'abord les objectifs.
            $this->repartirPool($eligibles, $allocations, $parts, $cle, $epargneMensuelle);
            $this->repartirPool($eligibles, $allocations, $parts, $cle, $reserveBonus);

            // Le taux objectifs n'est prélevé sur le salaire dépensable que s'il reste un besoin.
            $preleve = $this->repartirPool($eligibles, $allocations, $parts, $cle, $prelevementTheorique);
            $prelevements[$cle] = round($preleve, 2);
        }

        return $this->cache[$user->id] = [
            'prelevements' => $prelevements,
            'allocations' => $allocations,
            'parts' => $parts,
        ];
    }

    public function salaireEncoreDepensable(User $user, Budget $budget): float
    {
        return max(0, $this->salaireDepensable($user, $budget) - $this->prelevementPourPeriode(
            $user,
            (int) $budget->mois,
            (int) $budget->annee
        ));
    }

    /**
     * @param  Collection<int, ObjectifEpargne>  $eligibles
     * @param  array<int, float>  $allocations
     * @param  array<int, array<string, float>>  $parts
     */
    private function repartirPool($eligibles, array &$allocations, array &$parts, string $cle, float $pool): float
    {
        $utilise = 0.0;

        foreach ($eligibles as $objectif) {
            if ($pool <= 0) {
                break;
            }

            $deja = $allocations[$objectif->id] + (float) ($objectif->montant_verse ?? 0);
            $besoin = max(0, (float) $objectif->montant_cible - $deja);
            $prise = min($pool, $besoin);

            if ($prise <= 0) {
                continue;
            }

            $allocations[$objectif->id] += $prise;
            $parts[$objectif->id][$cle] = ($parts[$objectif->id][$cle] ?? 0) + $prise;
            $pool -= $prise;
            $utilise += $prise;
        }

        return $utilise;
    }

    private function couvrePeriode(ObjectifEpargne $objectif, $debut, $fin): bool
    {
        $debutObjectif = $objectif->date_debut?->copy()->startOfDay();
        if ($debutObjectif && $debutObjectif->gt($fin)) {
            return false;
        }

        $finObjectif = $objectif->date_fin?->copy()->endOfDay();
        if ($finObjectif && $finObjectif->lt($debut)) {
            return false;
        }

        return true;
    }

    private function comparerPriorite(ObjectifEpargne $a, ObjectifEpargne $b): int
    {
        $aSansEcheance = $a->date_fin === null;
        $bSansEcheance = $b->date_fin === null;

        if ($aSansEcheance !== $bSansEcheance) {
            return $aSansEcheance ? 1 : -1;
        }

        if (! $aSansEcheance && ! $bSansEcheance) {
            $cmp = $a->date_fin->timestamp <=> $b->date_fin->timestamp;
            if ($cmp !== 0) {
                return $cmp;
            }
        }

        return $a->id <=> $b->id;
    }

    private function clePeriode(int $mois, int $annee): string
    {
        return sprintf('%d-%02d', $annee, $mois);
    }
}
