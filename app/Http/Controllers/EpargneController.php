<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ResolvesBudgetPeriod;
use App\Models\Budget;
use App\Models\Epargne;
use App\Models\ObjectifEpargne;
use App\Models\Revenu;
use App\Services\BudgetPeriodService;
use App\Services\EpargneObjectifService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class EpargneController extends Controller
{
    use ResolvesBudgetPeriod;

    private function getBudgetOuCreer(int $mois, int $annee): Budget
    {
        return Budget::firstOrCreate(
            ['user_id' => Auth::id(), 'mois' => $mois, 'annee' => $annee],
            ['salaire_fixe' => 0, 'solde_charges' => 0, 'epargne_objectif' => 0]
        );
    }

    private function objectifsService(): EpargneObjectifService
    {
        return app(EpargneObjectifService::class);
    }

    private function recalculerObjectifs(): array
    {
        return $this->objectifsService()->recalculer(Auth::user());
    }

    public function index(Request $request)
    {
        $user = Auth::user();
        ['mois' => $mois, 'annee' => $annee] = $this->resolveMoisAnnee($request, $user, allowFuture: true);

        $periodeLabel = BudgetPeriodService::label($user, $mois, $annee);
        $estPeriodeCourante = BudgetPeriodService::estPeriodeCourante($user, $mois, $annee);
        $estPeriodePassee = BudgetPeriodService::estPeriodePassee($user, $mois, $annee);
        $estPeriodeFuture = BudgetPeriodService::estPeriodeFuture($user, $mois, $annee);

        $budget = $this->getBudgetOuCreer($mois, $annee);
        $epargne = $budget->epargne;

        $this->recalculerObjectifs();
        $objectifsService = $this->objectifsService();
        $objectifsSalairePct = $objectifsService->taux($user);
        $salaireDepensable = $objectifsService->salaireDepensable($user, $budget);
        $prelevementObjectifs = $objectifsService->prelevementPourPeriode($user, $mois, $annee);
        $epargneSalaire = $objectifsService->epargneSalaire($user, $budget);
        $reserveBonus = (float) Revenu::sumReserve($budget->revenus()->with('quotaLog')->get());

        // Objectifs personnels (multi-mois)
        $objectifs = ObjectifEpargne::where('user_id', Auth::id())
            ->orderBy('atteint')
            ->orderByRaw('date_fin IS NULL')
            ->orderBy('date_fin')
            ->get();

        $partsObjectifs = [];
        foreach ($objectifs as $objectif) {
            $partsObjectifs[$objectif->id] = $objectifsService->partPourObjectif($user, $objectif->id, $mois, $annee);
        }

        // Historique : 12 dernières périodes budgétaires
        $historique = [];
        $pm = $mois;
        $pa = $annee;
        for ($i = 0; $i < 12; $i++) {
            $b = Budget::where('user_id', $user->id)
                ->where('mois', $pm)
                ->where('annee', $pa)
                ->with('epargne')
                ->first();

            $historique[] = [
                'label' => BudgetPeriodService::label($user, $pm, $pa),
                'objectif' => (int) ($b?->epargne?->objectif ?? 0),
                'reel' => (int) ($b?->epargne?->reel ?? 0),
                'deficit' => $b?->epargne ? (int) max(0, $b->epargne->objectif - $b->epargne->reel) : 0,
                'mois' => $pm,
                'annee' => $pa,
                'actif' => $pm === $mois && $pa === $annee,
            ];
            $prec = BudgetPeriodService::periodePrecedente($pm, $pa);
            $pm = $prec['mois'];
            $pa = $prec['annee'];
        }
        $historique = array_reverse($historique);

        $totalObjectif = collect($historique)->sum('objectif');
        $totalReel = collect($historique)->sum('reel');
        $totalDeficit = collect($historique)->sum('deficit');
        $tauxRealisation = $totalObjectif > 0
            ? round($totalReel / $totalObjectif * 100)
            : 0;

        return view('epargne.index', compact(
            'budget', 'epargne', 'mois', 'annee',
            'objectifs', 'historique',
            'totalObjectif', 'totalReel', 'totalDeficit', 'tauxRealisation',
            'periodeLabel', 'estPeriodeCourante', 'estPeriodePassee', 'estPeriodeFuture',
            'objectifsSalairePct', 'salaireDepensable', 'prelevementObjectifs', 'epargneSalaire',
            'reserveBonus',
            'partsObjectifs',
        ));
    }

    // Suivi mensuel (reel épargné ce mois)
    public function updateMensuel(Request $request, Budget $budget)
    {
        $this->authorize('update', $budget);

        if (BudgetPeriodService::estPeriodePassee(Auth::user(), $budget->mois, $budget->annee)) {
            return back()->withErrors(['objectif' => 'Cette période est clôturée.']);
        }

        $data = $request->validate([
            'objectif' => ['required', 'integer', 'min:0'],
            'reel' => ['required', 'integer', 'min:0'],
            'analyse' => ['nullable', 'string', 'max:500'],
        ]);

        $deficit = max(0, $data['objectif'] - $data['reel']);

        Epargne::updateOrCreate(
            ['budget_id' => $budget->id],
            ['objectif' => $data['objectif'], 'reel' => $data['reel'],
                'deficit' => $deficit, 'analyse' => $data['analyse'] ?? null]
        );
        $budget->update(['epargne_objectif' => $data['objectif']]);
        $this->recalculerObjectifs();

        $msg = $deficit > 0
            ? 'Suivi enregistré. Déficit : '.money($deficit).'.'
            : "Objectif mensuel atteint \u{1F389}";

        return back()->with('success', $msg);
    }

    // Créer un objectif d'épargne personnel
    public function storeObjectif(Request $request)
    {
        $data = $request->validate([
            'nom' => ['required', 'string', 'max:100'],
            'montant_cible' => ['required', 'integer', 'min:1'],
            'date_debut' => ['required', 'date'],
            'date_fin' => ['nullable', 'date', 'after:date_debut'],
            'couleur' => ['nullable', 'string', 'max:20'],
            'icone' => ['nullable', 'string', 'max:50'],
            'note' => ['nullable', 'string', 'max:500'],
            'objectifs_salaire_pct' => ['nullable', 'integer', 'min:0', 'max:'.EpargneObjectifService::MAX_PCT],
        ]);

        if (array_key_exists('objectifs_salaire_pct', $data) && $data['objectifs_salaire_pct'] !== null) {
            Auth::user()->update(['objectifs_salaire_pct' => $data['objectifs_salaire_pct']]);
        }

        unset($data['objectifs_salaire_pct']);

        ObjectifEpargne::create(array_merge($data, [
            'user_id' => Auth::id(),
            'montant_actuel' => 0,
            'montant_verse' => 0,
            'couleur' => $data['couleur'] ?? '#006c49',
            'icone' => $data['icone'] ?? 'savings',
        ]));
        $this->recalculerObjectifs();

        return back()->with('success', "Objectif « {$data['nom']} » créé.");
    }

    // Verser un montant vers un objectif
    public function verserObjectif(Request $request, ObjectifEpargne $objectif)
    {
        $this->authorize('update', $objectif);

        $data = $request->validate([
            'montant' => ['required', 'integer', 'min:1'],
        ]);

        $objectif->update([
            'montant_verse' => (float) $objectif->montant_verse + $data['montant'],
        ]);
        $this->recalculerObjectifs();

        return back()->with('success', 'Versement enregistré.');
    }

    // Supprimer un objectif
    public function destroyObjectif(ObjectifEpargne $objectif)
    {
        $this->authorize('delete', $objectif);
        $objectif->delete();
        $this->recalculerObjectifs();

        return back()->with('success', 'Objectif supprimé.');
    }
}
