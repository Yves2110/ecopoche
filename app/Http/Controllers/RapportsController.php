<?php

namespace App\Http\Controllers;

use App\Models\Budget;
use App\Models\Dette;
use App\Models\Remboursement;
use App\Models\Revenu;
use App\Models\User;
use App\Services\BudgetPeriodService;
use App\Services\EpargneObjectifService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class RapportsController extends Controller
{
    /**
     * @return array{mois: int, annee: int}
     */
    private function periodeDemandee(Request $request): array
    {
        /** @var User $user */
        $user = Auth::user();
        $courant = BudgetPeriodService::resolvePeriode($user);

        return [
            'mois' => (int) $request->get('mois', $courant['mois']),
            'annee' => (int) $request->get('annee', $courant['annee']),
        ];
    }

    private function getUserBudgets(int $moisDebut, int $anneeDebut, int $nbMois = 12): array
    {
        /** @var User $user */
        $user = Auth::user();
        $data = [];

        $periodes = [];
        $pm = $moisDebut;
        $pa = $anneeDebut;
        for ($i = 0; $i < $nbMois; $i++) {
            $periodes[] = ['mois' => $pm, 'annee' => $pa];
            $prec = BudgetPeriodService::periodePrecedente($pm, $pa);
            $pm = $prec['mois'];
            $pa = $prec['annee'];
        }
        $periodes = array_reverse($periodes);

        foreach ($periodes as $periode) {
            $mois = $periode['mois'];
            $annee = $periode['annee'];
            $budget = Budget::where('user_id', $user->id)
                ->where('mois', $mois)
                ->where('annee', $annee)
                ->with(['revenus.quotaLog', 'depenses.categorie', 'epargne'])
                ->first();

            $revenus = $budget?->revenus ?? collect();
            $depenses = $budget?->depenses ?? collect();
            $salaire = (int) ($budget?->salaire_fixe ?? 0);

            $bonusDepensable = (int) Revenu::sumDepensable($revenus);
            $bonusEpargne = (int) Revenu::sumReserve($revenus);

            $objectifsService = app(EpargneObjectifService::class);
            $epargneSalaire = $budget
                ? (int) round($objectifsService->epargneSalaire($user, $budget))
                : 0;
            $prelevementObjectifs = (int) round($objectifsService->prelevementPourPeriode($user, $mois, $annee));

            $totalDep = (int) $depenses->sum('montant');
            $revenuTotal = $salaire - $epargneSalaire - $prelevementObjectifs + $bonusDepensable;
            $solde = $revenuTotal - $totalDep;

            $epargne = (int) ($budget?->epargne?->reel ?? ($epargneSalaire + $prelevementObjectifs + $bonusEpargne));

            $data[] = [
                'label' => BudgetPeriodService::label($user, $mois, $annee),
                'mois' => $mois,
                'annee' => $annee,
                'salaire' => $salaire,
                'bonus_dispo' => $bonusDepensable,
                'epargne_salaire' => $epargneSalaire,
                'epargne_objectifs' => $prelevementObjectifs,
                'bonus_epargne' => $bonusEpargne,
                'revenu' => $revenuTotal,
                'depenses' => $totalDep,
                'solde' => $solde,
                'epargne' => $epargne,
                'actif' => BudgetPeriodService::estPeriodeCourante($user, $mois, $annee),
                'budget' => $budget,
            ];
        }

        return $data;
    }

    private function buildAggregats(array $historique): array
    {
        $totalRevenu = collect($historique)->sum('revenu');
        $totalDepenses = collect($historique)->sum('depenses');
        $totalEpargne = collect($historique)->sum('epargne');
        $tauxEpargne = $totalRevenu > 0 ? round($totalEpargne / $totalRevenu * 100) : 0;

        $topCategories = collect();
        foreach ($historique as $h) {
            if ($h['budget']) {
                foreach ($h['budget']->depenses as $dep) {
                    $nom = $dep->categorie?->nom ?? 'Autres';
                    $col = $dep->categorie?->couleur ?? '#6B7280';
                    if (! $topCategories->has($nom)) {
                        $topCategories->put($nom, ['nom' => $nom, 'couleur' => $col, 'total' => 0]);
                    }
                    $topCategories[$nom] = array_merge($topCategories[$nom], [
                        'total' => $topCategories[$nom]['total'] + (int) $dep->montant,
                    ]);
                }
            }
        }
        $topCategories = $topCategories->sortByDesc('total')->take(5)->values();

        return compact('totalRevenu', 'totalDepenses', 'totalEpargne', 'tauxEpargne', 'topCategories');
    }

    private function anneesDisponibles(): array
    {
        return Budget::where('user_id', Auth::id())
            ->selectRaw('DISTINCT annee')
            ->orderByDesc('annee')
            ->pluck('annee')
            ->toArray();
    }

    /**
     * Récupère les dettes actives + remboursements du mois pour l'export.
     */
    private function getDettesExport(?int $mois = null, ?int $annee = null): array
    {
        $userId = Auth::id();
        $dettes = Dette::where('user_id', $userId)
            ->with('remboursements')
            ->withSum('remboursements as remboursements_sum_montant', 'montant')
            ->orderByDesc('created_at')
            ->get();

        // Remboursements du mois (si mois/annee fournis)
        $remboursementsMois = collect();
        if ($mois && $annee) {
            /** @var User $user */
            $user = Auth::user();
            [$debut, $fin] = BudgetPeriodService::bornes($user, $mois, $annee);
            $remboursementsMois = Remboursement::whereHas('dette', fn ($q) => $q->where('user_id', $userId))
                ->whereBetween('date', [$debut->toDateString(), $fin->toDateString()])
                ->with('dette')
                ->orderBy('date')
                ->get();
        }

        $empruntsActifs = $dettes->where('type', 'emprunt')->whereIn('statut', ['actif', 'en_retard']);
        $pretsActifs = $dettes->where('type', 'pret')->whereIn('statut', ['actif', 'en_retard']);

        return [
            'dettes' => $dettes,
            'remboursementsMois' => $remboursementsMois,
            'totalEmpruntsRestant' => (int) $empruntsActifs->sum(fn ($d) => $d->montant_restant),
            'totalPretsRestant' => (int) $pretsActifs->sum(fn ($d) => $d->montant_restant),
            'nbEmpruntsActifs' => $empruntsActifs->count(),
            'nbPretsActifs' => $pretsActifs->count(),
        ];
    }

    public function index(Request $request): View
    {
        /** @var User $user */
        $user = Auth::user();
        ['mois' => $mois, 'annee' => $annee] = $this->periodeDemandee($request);
        $nbMois = (int) $request->get('periode', 12);
        if (! in_array($nbMois, [6, 12])) {
            $nbMois = 12;
        }

        $historique = $this->getUserBudgets($mois, $annee, $nbMois);
        $agg = $this->buildAggregats($historique);
        $periodeBudgetLabel = BudgetPeriodService::label($user, $mois, $annee);

        $budgetActif = Budget::where('user_id', $user->id)
            ->where('mois', $mois)->where('annee', $annee)
            ->with(['revenus.quotaLog', 'depenses.categorie', 'epargne'])
            ->first();

        $anneesDisponibles = $this->anneesDisponibles();

        return view('rapports.index', array_merge(compact(
            'historique', 'mois', 'annee', 'nbMois', 'budgetActif', 'anneesDisponibles', 'periodeBudgetLabel'
        ), $agg));
    }

    public function exportPdfComparatif(Request $request): Response
    {
        /** @var User $user */
        $user = Auth::user();
        ['mois' => $mois, 'annee' => $annee] = $this->periodeDemandee($request);
        $nbMois = (int) $request->get('periode', 12);
        if (! in_array($nbMois, [6, 12])) {
            $nbMois = 12;
        }

        $historique = $this->getUserBudgets($mois, $annee, $nbMois);
        $agg = $this->buildAggregats($historique);
        $periodeLabel = $nbMois === 6 ? '6 derniers mois' : '12 derniers mois';
        $filename = 'ecopoche_comparatif_'.$annee.'_'.$mois.'.pdf';
        $dettesData = $this->getDettesExport();

        $pdf = Pdf::loadView('rapports.pdf.comparatif', array_merge(
            compact('historique', 'user', 'periodeLabel', 'mois', 'annee', 'dettesData'),
            $agg
        ))->setPaper('a4', 'landscape');

        return $pdf->download($filename);
    }

    public function exportCsvComparatif(Request $request): Response
    {
        /** @var User $user */
        $user = Auth::user();
        ['mois' => $mois, 'annee' => $annee] = $this->periodeDemandee($request);
        $nbMois = (int) $request->get('periode', 12);
        if (! in_array($nbMois, [6, 12])) {
            $nbMois = 12;
        }

        $historique = $this->getUserBudgets($mois, $annee, $nbMois);
        $agg = $this->buildAggregats($historique);

        $periodeLabel = $nbMois === 6 ? '6 derniers mois' : '12 derniers mois';
        $filename = 'ecopoche_comparatif_'.$annee.'_'.$mois.'.csv';

        $lines = [];
        $lines[] = "EcoPoche — Rapport comparatif : {$periodeLabel}";
        $lines[] = 'Généré le : '.now()->translatedFormat('d F Y à H:i');
        $lines[] = '';
        $lines[] = implode(';', ['Mois', 'Revenus', 'Dépenses', 'Solde', 'Épargne', 'Taux épargne %', 'Santé']);

        foreach (array_reverse($historique) as $h) {
            $taux = $h['revenu'] > 0 ? round($h['depenses'] / $h['revenu'] * 100) : 0;
            $sante = match (true) {
                $h['revenu'] == 0 => '—',
                $h['solde'] < 0 => 'Dépassé',
                $taux >= 70 => 'Attention',
                default => 'Sain',
            };
            $tauxEp = $h['revenu'] > 0 ? round($h['epargne'] / $h['revenu'] * 100, 1) : 0;
            $lines[] = implode(';', [
                $h['label'],
                $h['revenu'],
                $h['depenses'],
                $h['solde'],
                $h['epargne'],
                $tauxEp,
                $sante,
            ]);
        }
        $lines[] = '';
        $lines[] = implode(';', ['TOTAL', $agg['totalRevenu'], $agg['totalDepenses'],
            $agg['totalRevenu'] - $agg['totalDepenses'], $agg['totalEpargne'], $agg['tauxEpargne'].'%', '']);

        $lines[] = '';
        $lines[] = 'TOP CATÉGORIES';
        $lines[] = implode(';', ['Catégorie', 'Total dépensé']);
        foreach ($agg['topCategories'] as $cat) {
            $lines[] = implode(';', [$cat['nom'], $cat['total']]);
        }

        // Section Emprunts & Prêts
        $dettesData = $this->getDettesExport();
        $lines[] = '';
        $lines[] = 'EMPRUNTS & PRÊTS';
        $lines[] = implode(';', ['Type', 'Contrepartie', 'Montant initial', 'Remboursé', 'Restant', 'Statut', 'Échéance']);
        foreach ($dettesData['dettes'] as $d) {
            $lines[] = implode(';', [
                ucfirst($d->type),
                $d->partie,
                (int) $d->montant_initial,
                (int) $d->montant_rembourse,
                (int) $d->montant_restant,
                ucfirst(str_replace('_', ' ', $d->statut)),
                $d->date_echeance ? $d->date_echeance->format('d/m/Y') : '—',
            ]);
        }

        $content = "\xEF\xBB\xBF".implode("\r\n", $lines);

        return response($content, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    public function bilanAnnuel(Request $request): View
    {
        /** @var User $user */
        $user = Auth::user();
        $annee = (int) $request->get('annee', now()->year - 1);

        // Les 12 mois de l'année sélectionnée
        $historique = $this->getUserBudgets(12, $annee, 12);

        $agg = $this->buildAggregats($historique);
        $anneesDisponibles = $this->anneesDisponibles();

        // Meilleur et pire mois
        $meilleurMois = collect($historique)->filter(fn ($h) => $h['revenu'] > 0)
            ->sortByDesc(fn ($h) => $h['solde'])->first();
        $pireMois = collect($historique)->filter(fn ($h) => $h['revenu'] > 0)
            ->sortBy(fn ($h) => $h['solde'])->first();

        return view('rapports.bilan-annuel', array_merge(compact(
            'historique', 'annee', 'anneesDisponibles', 'meilleurMois', 'pireMois'
        ), $agg));
    }

    public function exportPdfBilanAnnuel(Request $request): Response
    {
        /** @var User $user */
        $user = Auth::user();
        $annee = (int) $request->get('annee', now()->year - 1);

        $historique = $this->getUserBudgets(12, $annee, 12);
        $agg = $this->buildAggregats($historique);

        $meilleurMois = collect($historique)->filter(fn ($h) => $h['revenu'] > 0)
            ->sortByDesc(fn ($h) => $h['solde'])->first();
        $pireMois = collect($historique)->filter(fn ($h) => $h['revenu'] > 0)
            ->sortBy(fn ($h) => $h['solde'])->first();

        $periodeLabel = "Bilan annuel {$annee}";
        $filename = "ecopoche_bilan_annuel_{$annee}.pdf";
        $dettesData = $this->getDettesExport();

        $pdf = Pdf::loadView('rapports.pdf.comparatif', array_merge(
            compact('historique', 'user', 'periodeLabel', 'annee', 'meilleurMois', 'pireMois', 'dettesData'),
            $agg,
            ['mois' => 12]
        ))->setPaper('a4', 'landscape');

        return $pdf->download($filename);
    }

    private function saveChartImageTemp(?string $base64): ?string
    {
        if (! $base64 || ! str_starts_with($base64, 'data:image/png;base64,')) {
            return null;
        }
        $data = base64_decode(substr($base64, strlen('data:image/png;base64,')));
        $tmpPath = sys_get_temp_dir().'/ecopoche_chart_'.uniqid().'.png';
        file_put_contents($tmpPath, $data);

        return $tmpPath;
    }

    public function exportPdfAvecGraphique(Request $request): Response
    {
        /** @var User $user */
        $user = Auth::user();
        ['mois' => $mois, 'annee' => $annee] = $this->periodeDemandee($request);
        $nbMois = (int) $request->get('periode', 12);
        if (! in_array($nbMois, [6, 12])) {
            $nbMois = 12;
        }

        $tmpChart = $this->saveChartImageTemp($request->input('chart_image'));
        $chartImage = $tmpChart ? 'file:///'.str_replace('\\', '/', $tmpChart) : null;

        $historique = $this->getUserBudgets($mois, $annee, $nbMois);
        $agg = $this->buildAggregats($historique);
        $periodeLabel = $nbMois === 6 ? '6 derniers mois' : '12 derniers mois';
        $filename = 'ecopoche_comparatif_'.$annee.'_'.$mois.'.pdf';
        $dettesData = $this->getDettesExport();

        $pdf = Pdf::loadView('rapports.pdf.comparatif', array_merge(
            compact('historique', 'user', 'periodeLabel', 'mois', 'annee', 'chartImage', 'dettesData'),
            $agg
        ))->setPaper('a4', 'landscape');

        $response = $pdf->download($filename);
        if ($tmpChart && file_exists($tmpChart)) {
            @unlink($tmpChart);
        }

        return $response;
    }

    public function exportPdfBilanAnnuelGraphique(Request $request): Response
    {
        /** @var User $user */
        $user = Auth::user();
        $annee = (int) $request->get('annee', now()->year - 1);

        $tmpChart = $this->saveChartImageTemp($request->input('chart_image'));
        $chartImage = $tmpChart ? 'file:///'.str_replace('\\', '/', $tmpChart) : null;

        $historique = $this->getUserBudgets(12, $annee, 12);
        $agg = $this->buildAggregats($historique);

        $meilleurMois = collect($historique)->filter(fn ($h) => $h['revenu'] > 0)
            ->sortByDesc(fn ($h) => $h['solde'])->first();
        $pireMois = collect($historique)->filter(fn ($h) => $h['revenu'] > 0)
            ->sortBy(fn ($h) => $h['solde'])->first();

        $periodeLabel = "Bilan annuel {$annee}";
        $filename = "ecopoche_bilan_annuel_{$annee}.pdf";
        $dettesData = $this->getDettesExport();

        $pdf = Pdf::loadView('rapports.pdf.comparatif', array_merge(
            compact('historique', 'user', 'periodeLabel', 'annee', 'meilleurMois', 'pireMois', 'chartImage', 'dettesData'),
            $agg,
            ['mois' => 12]
        ))->setPaper('a4', 'landscape');

        $response = $pdf->download($filename);
        if ($tmpChart && file_exists($tmpChart)) {
            @unlink($tmpChart);
        }

        return $response;
    }

    public function exportCsv(Request $request): Response
    {
        /** @var User $user */
        $user = Auth::user();
        ['mois' => $mois, 'annee' => $annee] = $this->periodeDemandee($request);

        $budget = Budget::where('user_id', $user->id)
            ->where('mois', $mois)->where('annee', $annee)
            ->first();

        $depenses = $budget
            ? $budget->depenses()->with('categorie')->orderBy('date')->get()
            : collect();

        $dettesData = $this->getDettesExport($mois, $annee);

        $moisLabel = str_replace([' ', '–'], ['_', '-'], BudgetPeriodService::label($user, $mois, $annee));
        $filename = "ecopoche_depenses_{$moisLabel}.csv";

        $lines = [];
        $lines[] = implode(';', ['Date', 'Catégorie', 'Désignation', 'Montant ('.devise().')', 'Imprévue']);
        foreach ($depenses as $dep) {
            $lines[] = implode(';', [
                $dep->date->format('d/m/Y'),
                $dep->categorie?->nom ?? 'Autres',
                $dep->note ?? '',
                (int) $dep->montant,
                $dep->imprevue ? 'Oui' : 'Non',
            ]);
        }
        $lines[] = '';
        $lines[] = implode(';', ['', '', 'TOTAL', (int) $depenses->sum('montant'), '']);

        // Section Emprunts & Prêts
        $lines[] = '';
        $lines[] = 'EMPRUNTS & PRÊTS';
        $lines[] = implode(';', ['Emprunts actifs', $dettesData['nbEmpruntsActifs'], 'Restant', money_plain($dettesData['totalEmpruntsRestant'])]);
        $lines[] = implode(';', ['Prêts actifs', $dettesData['nbPretsActifs'], 'Restant', money_plain($dettesData['totalPretsRestant'])]);

        if ($dettesData['remboursementsMois']->isNotEmpty()) {
            $lines[] = '';
            $lines[] = 'REMBOURSEMENTS DU MOIS';
            $lines[] = implode(';', ['Date', 'Type', 'Contrepartie', 'Montant ('.devise().')', 'Note']);
            foreach ($dettesData['remboursementsMois'] as $r) {
                $lines[] = implode(';', [
                    $r->date->format('d/m/Y'),
                    ucfirst($r->dette->type ?? ''),
                    $r->dette->partie ?? '',
                    (int) $r->montant,
                    $r->note ?? '',
                ]);
            }
            $lines[] = implode(';', ['', '', 'TOTAL', (int) $dettesData['remboursementsMois']->sum('montant'), '']);
        }

        $content = "\xEF\xBB\xBF".implode("\r\n", $lines);

        return response($content, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    public function exportPdf(Request $request): Response
    {
        /** @var User $user */
        $user = Auth::user();
        ['mois' => $mois, 'annee' => $annee] = $this->periodeDemandee($request);

        $budget = Budget::where('user_id', $user->id)
            ->where('mois', $mois)->where('annee', $annee)
            ->with(['revenus.quotaLog', 'depenses.categorie', 'epargne'])
            ->first();

        $revenus = $budget?->revenus ?? collect();
        $depenses = $budget ? $budget->depenses()->with('categorie')->orderBy('date')->get() : collect();
        $totalDepensable = (int) Revenu::sumDepensable($revenus);
        $totalDepenses = (int) $depenses->sum('montant');
        $salaire = (int) ($budget?->salaire_fixe ?? 0);
        $objectifsService = app(EpargneObjectifService::class);
        $epargneSalaire = $budget
            ? (int) round($objectifsService->epargneSalaire($user, $budget))
            : (int) round($salaire * (($user->epargne_salaire_pct ?? 0) / 100));
        $prelevementObjectifs = (int) round($objectifsService->prelevementPourPeriode($user, $mois, $annee));
        $solde = $salaire - $epargneSalaire - $prelevementObjectifs + $totalDepensable - $totalDepenses;
        $epargne = $budget?->epargne;

        $revenuTotal = $salaire - $epargneSalaire - $prelevementObjectifs + $totalDepensable;
        $sante = match (true) {
            $revenuTotal == 0 => 'neutre',
            $totalDepenses == 0 => 'sain',
            $solde > 0 && $revenuTotal > 0 && $totalDepenses / $revenuTotal < 0.7 => 'sain',
            $solde > 0 => 'attention',
            default => 'critique',
        };

        $parCategorie = $depenses->groupBy('categorie_id')
            ->map(fn ($items) => [
                'total' => (int) $items->sum('montant'),
                'nom' => $items->first()->categorie?->nom ?? 'Autres',
                'couleur' => $items->first()->categorie?->couleur ?? '#6B7280',
            ])
            ->sortByDesc('total')
            ->take(8);

        $moisLabel = BudgetPeriodService::label($user, $mois, $annee);
        $filename = 'ecopoche_bilan_'.str_replace([' ', '–'], ['_', '-'], $moisLabel).'.pdf';

        $dettesData = $this->getDettesExport($mois, $annee);

        $pdf = Pdf::loadView('rapports.pdf.bilan', compact(
            'budget', 'user', 'revenus', 'depenses', 'epargne',
            'totalDepensable', 'totalDepenses', 'solde', 'sante', 'salaire',
            'parCategorie', 'moisLabel', 'mois', 'annee', 'dettesData'
        ))->setPaper('a4', 'portrait');

        return $pdf->download($filename);
    }
}
