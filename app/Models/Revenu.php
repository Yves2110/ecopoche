<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Revenu extends Model
{
    protected $fillable = [
        'budget_id', 'dette_id', 'remboursement_id',
        'type', 'montant_brut',
        'montant_quota', 'montant_dispo',
        'date', 'description', 'quota_applique',
    ];

    protected $casts = [
        'montant_brut' => 'decimal:2',
        'montant_quota' => 'decimal:2',
        'montant_dispo' => 'decimal:2',
        'quota_applique' => 'boolean',
        'date' => 'date',
    ];

    public function budget(): BelongsTo
    {
        return $this->belongsTo(Budget::class);
    }

    public function quotaLog(): HasOne
    {
        return $this->hasOne(QuotaLog::class);
    }

    /**
     * Montant déjà débloqué depuis la réserve (quota_logs.debloquer).
     */
    public function montantDebloque(): float
    {
        if (! $this->quota_applique) {
            return 0.0;
        }

        $log = $this->relationLoaded('quotaLog')
            ? $this->quotaLog
            : $this->quotaLog()->first();

        return (float) ($log?->debloquer ?? 0);
    }

    /**
     * Part utilisable immédiatement (solde dépensable, dépenses).
     * - Avec quota : part initiale (montant_quota) + montants débloqués
     * - Sans quota (ex. prêt/emprunt lié) : 100 % dans montant_dispo
     */
    public function montantDepensable(): float
    {
        if (! $this->quota_applique) {
            return (float) $this->montant_dispo;
        }

        return (float) $this->montant_quota + $this->montantDebloque();
    }

    /** Réserve bonus encore bloquée, 0 si pas de quota. */
    public function montantReserve(): float
    {
        if (! $this->quota_applique) {
            return 0.0;
        }

        return max(0.0, (float) $this->montant_dispo - $this->montantDebloque());
    }

    /** @param  iterable<Revenu>  $revenus */
    public static function sumDepensable(iterable $revenus): float
    {
        $total = 0.0;
        foreach ($revenus as $revenu) {
            $total += $revenu->montantDepensable();
        }

        return $total;
    }

    /** @param  iterable<Revenu>  $revenus */
    public static function sumReserve(iterable $revenus): float
    {
        $total = 0.0;
        foreach ($revenus as $revenu) {
            $total += $revenu->montantReserve();
        }

        return $total;
    }

    protected static function booted(): void
    {
        static::creating(function (Revenu $revenu) {
            if ($revenu->dette_id !== null || $revenu->remboursement_id !== null) {
                return;
            }

            if (in_array($revenu->type, ['bonus', 'extra'])) {
                $tauxPct = (int) (auth()->user()?->quota_taux ?? 30);
                $taux = $tauxPct / 100;
                $revenu->montant_quota = round($revenu->montant_brut * $taux, 2);
                $revenu->montant_dispo = round($revenu->montant_brut * (1 - $taux), 2);
                $revenu->quota_applique = true;
            } else {
                $revenu->montant_quota = 0;
                $revenu->montant_dispo = $revenu->montant_brut;
                $revenu->quota_applique = false;
            }
        });
    }
}
