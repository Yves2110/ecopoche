<?php

use Illuminate\Support\Facades\Schedule;

// Récapitulatif mensuel : chaque jour à 8h00, filtré par jour_bilan_email
Schedule::command('ecopoche:recap-hebdomadaire')
    ->dailyAt('08:00')
    ->withoutOverlapping()
    ->onFailure(fn () => logger()->error('ecopoche:recap-hebdomadaire a échoué'));

// Vérification des budgets critiques : tous les jours à 18h00
Schedule::command('ecopoche:verifier-budgets-critiques')
    ->dailyAt('18:00')
    ->withoutOverlapping()
    ->onFailure(fn () => logger()->error('ecopoche:verifier-budgets-critiques a échoué'));

// Vérification des échéances emprunts/prêts : tous les jours à 9h00
Schedule::command('ecopoche:verifier-echeances-dettes')
    ->dailyAt('09:00')
    ->withoutOverlapping()
    ->onFailure(fn () => logger()->error('ecopoche:verifier-echeances-dettes a échoué'));

// Dépenses et revenus récurrents : chaque jour à 6h00
Schedule::command('ecopoche:generer-recurrences')
    ->dailyAt('06:00')
    ->withoutOverlapping()
    ->onFailure(fn () => logger()->error('ecopoche:generer-recurrences a échoué'));
