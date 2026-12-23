<x-layouts.app title="Revenus" pageTitle="Revenus" pageSubtitle="Gestion du salaire et des gains variables"
    monthSelector :period-mois="$mois" :period-annee="$annee" :periode-label="$periodeLabel" period-route="revenus.index">

{{-- ===== SÉLECTEUR PÉRIODE ===== --}}
<x-period-nav :mois="$mois" :annee="$annee" :periode-label="$periodeLabel" route-name="revenus.index" class="mb-5" />

@if($estPeriodePassee ?? false)
<div class="soft-card p-4 mb-4 flex items-start gap-3 border-[#E5E7EB] bg-[#F8FAFC]">
    <span class="material-symbols-outlined text-[#6B7280]">inventory_2</span>
    <div>
        <p class="font-semibold text-sm text-[#374151]">Période clôturée</p>
        <p class="text-xs text-[#6B7280] mt-0.5">Consultation seule. Les revenus et le salaire de cette période ne peuvent plus être modifiés.</p>
    </div>
</div>
@elseif($estPeriodeFuture ?? false)
<div class="soft-card p-4 mb-4 flex items-start gap-3 border-blue-200 bg-blue-50">
    <span class="material-symbols-outlined text-blue-600">event_upcoming</span>
    <div>
        <p class="font-semibold text-sm text-blue-900">Période à venir</p>
        <p class="text-xs text-blue-700 mt-0.5">Vous pouvez déjà préparer le salaire fixe. Les revenus variables seront à saisir quand la période sera active.</p>
    </div>
</div>
@elseif(($estPeriodeCourante ?? true) && (int) $budget->salaire_fixe === 0 && $revenus->isEmpty())
<div class="soft-card p-4 mb-4 flex items-start gap-3 border-amber-200 bg-amber-50">
    <span class="material-symbols-outlined text-amber-600">edit_calendar</span>
    <div>
        <p class="font-semibold text-sm text-amber-900">Nouvelle période — {{ $periodeLabel }}</p>
        <p class="text-xs text-amber-700 mt-0.5">Saisissez votre salaire fixe pour cette période. Les bonus du mois précédent ne sont pas repris automatiquement.</p>
    </div>
</div>
@endif

{{-- ===== KPI REVENUS ===== --}}
<div class="grid grid-cols-2 lg:grid-cols-4 gap-4 mb-5">

    {{-- Salaire fixe --}}
    <div class="kpi-card">
        <div class="flex justify-between items-start mb-3">
            <span class="material-symbols-outlined text-[#6B7280] text-lg">wallet</span>
            @if($variationSalaire !== null)
                <span class="text-[10px] font-bold px-2 py-0.5 rounded-full {{ $variationSalaire >= 0 ? 'bg-[#d1fae5] text-[#065f46]' : 'bg-[#fee2e2] text-[#991b1b]' }}">
                    {{ $variationSalaire >= 0 ? '+' : '' }}{{ $variationSalaire }}%
                </span>
            @endif
        </div>
        <p class="kpi-label">Salaire fixe</p>
        <p class="kpi-value">{{ money((int)$budget->salaire_fixe) }}</p>
        @if($epargnesSalairePct > 0)
        <p class="text-[10px] text-[#006c49] font-semibold mt-1 flex items-center gap-1">
            <span class="material-symbols-outlined text-xs">savings</span>
            {{ $epargnesSalairePct }}% épargné → {{ money((int)$epargneSalaire) }}/mois
        </p>
        @endif
        @if(($prelevementObjectifs ?? 0) > 0)
        <p class="text-[10px] text-[#002452] font-semibold mt-1 flex items-center gap-1">
            <span class="material-symbols-outlined text-xs">flag</span>
            {{ $objectifsSalairePct }}% objectifs → {{ money((int)$prelevementObjectifs) }}/mois
        </p>
        @endif
    </div>

    {{-- Salaire disponible (après épargne programmée) --}}
    <div class="kpi-card border-[#006c49]/30 bg-[#006c49]/5">
        <div class="flex justify-between items-start mb-3">
            <span class="material-symbols-outlined text-[#006c49] text-lg">payments</span>
            @if($epargnesSalairePct > 0)
            <span class="text-[10px] bg-[#d1fae5] text-[#065f46] font-bold px-2 py-0.5 rounded-full">-{{ $epargnesSalairePct }}% épargne</span>
            @endif
            @if(($prelevementObjectifs ?? 0) > 0)
            <span class="text-[10px] bg-[#dbeafe] text-[#1e3a8a] font-bold px-2 py-0.5 rounded-full">-{{ $objectifsSalairePct }}% objectifs</span>
            @endif
        </div>
        <p class="kpi-label text-[#006c49]">Salaire dépensable</p>
        <p class="kpi-value text-[#006c49]">{{ money((int)$salaireDisponible) }}</p>
    </div>

    {{-- Réserve bonus/extras --}}
    <div class="kpi-card border-[#6366F1]/20 bg-[#6366F1]/5">
        <div class="flex justify-between items-start mb-3">
            <span class="material-symbols-outlined text-[#6366F1] text-lg">lock</span>
            <span class="text-[10px] bg-[#ede9fe] text-[#5b21b6] font-bold px-2 py-0.5 rounded-full">Réserve bonus</span>
        </div>
        <p class="kpi-label text-[#5b21b6]">Réserve bonus / extras</p>
        <p class="kpi-value text-[#5b21b6]">{{ money((int)($soldeReserve ?? $totalReserve)) }}</p>
    </div>

    {{-- Total épargne : salaire + bonus réserve --}}
    <div class="kpi-card {{ ($epargneSalaire + ($prelevementObjectifs ?? 0) + $totalReserve) > 0 ? 'border-[#006c49]/40 bg-[#006c49]/5' : '' }}">
        <div class="flex justify-between items-start mb-3">
            <span class="material-symbols-outlined text-[#006c49] text-lg">savings</span>
            <span class="text-[10px] bg-[#d1fae5] text-[#065f46] font-bold px-2 py-0.5 rounded-full">Total réserve</span>
        </div>
        <p class="kpi-label text-[#006c49]">Épargne totale du mois</p>
        <p class="kpi-value text-[#006c49]">{{ money((int)($epargneSalaire + ($prelevementObjectifs ?? 0) + $totalReserve)) }}</p>
        @if($epargneSalaire > 0 || ($prelevementObjectifs ?? 0) > 0 || $totalReserve > 0)
        <p class="text-[10px] text-[#6B7280] mt-1">
            Salaire {{ money((int)$epargneSalaire) }}
            @if(($prelevementObjectifs ?? 0) > 0) + Objectifs {{ money((int)$prelevementObjectifs) }} @endif
            @if($totalReserve > 0) + Bonus {{ number_format((int)$totalReserve) }} @endif
        </p>
        @endif
    </div>
</div>

<div class="grid grid-cols-12 gap-4">

    {{-- ===== COLONNE GAUCHE ===== --}}
    <div class="col-span-12 lg:col-span-7 space-y-4">

        {{-- Formulaire salaire fixe --}}
        <div class="soft-card p-5">
            <h3 class="font-headline text-base font-semibold text-[#1F2937] mb-4 flex items-center gap-2">
                <span class="material-symbols-outlined text-[#002452]">wallet</span>
                Salaire fixe — {{ $periodeLabel }}
            </h3>
            <form method="POST" action="{{ route('revenus.salaire.update', $budget) }}" class="flex gap-3 items-end flex-wrap">
                @csrf
                @method('POST')
                <div class="flex-1 min-w-48">
                    <label class="block text-xs font-semibold text-[#6B7280] mb-1.5 uppercase tracking-wide">Montant ({{ devise() }})</label>
                    <div class="flex items-center gap-2 border border-[#E5E7EB] rounded-lg overflow-hidden focus-within:border-[#002452] focus-within:ring-2 focus-within:ring-blue-100 bg-white">
                        <span class="pl-3 text-xs font-bold text-[#6B7280] whitespace-nowrap select-none">{{ devise() }}</span>
                        <input type="number" name="salaire_fixe" min="0" step="1"
                               value="{{ old('salaire_fixe', (int)$budget->salaire_fixe) }}"
                               inputmode="numeric" pattern="[0-9]*"
                               class="flex-1 pr-3 py-2.5 text-sm bg-transparent outline-none"
                               placeholder="0"
                               @if($estPeriodePassee ?? false) disabled @endif />
                    </div>
                </div>
                <button type="submit" class="btn-primary flex items-center gap-1.5" @if($estPeriodePassee ?? false) disabled @endif>
                    <span class="material-symbols-outlined text-base">save</span>
                    Enregistrer
                </button>
            </form>
            @error('salaire_fixe')
                <p class="text-[#EF4444] text-xs mt-2">{{ $message }}</p>
            @enderror

            @if((int) $budget->salaire_fixe === 0 && !($estPeriodePassee ?? false))
            <form method="POST" action="{{ route('revenus.salaire.copier_precedent') }}" class="mt-3">
                @csrf
                <input type="hidden" name="mois" value="{{ $mois }}" />
                <input type="hidden" name="annee" value="{{ $annee }}" />
                <button type="submit" class="text-xs font-semibold text-[#002452] hover:underline flex items-center gap-1">
                    <span class="material-symbols-outlined text-sm">content_copy</span>
                    Reprendre le salaire du mois précédent
                </button>
            </form>
            @endif

            {{-- Épargne programmée sur salaire --}}
            @if($epargnesSalairePct > 0 && $budget->salaire_fixe > 0)
            <div class="mt-4 p-3 bg-[#f0fdf4] border border-[#6ee7b7] rounded-xl flex items-center justify-between gap-3 flex-wrap">
                <div class="flex items-center gap-2">
                    <span class="material-symbols-outlined text-[#006c49] text-lg" style="font-variation-settings:'FILL' 1;">savings</span>
                    <div>
                        <p class="text-xs font-bold text-[#065f46]">Épargne programmée sur salaire fixe</p>
                        <p class="text-[11px] text-[#6B7280]">{{ $epargnesSalairePct }}% de votre salaire est automatiquement mis en réserve</p>
                    </div>
                </div>
                <div class="text-right flex-shrink-0">
                    <p class="font-headline font-bold text-[#006c49] text-base">{{ number_format((int)$epargneSalaire) }}</p>
                    <p class="text-[10px] text-[#6B7280]">Disponible : {{ money((int)$salaireDisponible) }}</p>
                    @if(($prelevementObjectifs ?? 0) > 0)
                    <p class="text-[10px] text-[#002452] mt-0.5">Objectifs : − {{ money((int)$prelevementObjectifs) }}</p>
                    @endif
                </div>
            </div>
            @elseif($epargnesSalairePct === 0)
            <div class="mt-4 p-3 bg-[#FFFBEB] border border-[#FDE68A] rounded-xl flex items-center gap-2">
                <span class="material-symbols-outlined text-[#D97706] text-base flex-shrink-0">info</span>
                <p class="text-[11px] text-[#92400E]">
                    Aucune épargne programmée sur le salaire fixe.
                    <a href="{{ route('profil.index') }}" class="font-bold underline">Configurer dans les Paramètres →</a>
                </p>
            </div>
            @endif
        </div>

        {{-- Formulaire ajout revenu variable --}}
        @if(!($estPeriodePassee ?? false) && !($estPeriodeFuture ?? false))
        <div class="soft-card p-5">
            <h3 class="font-headline text-base font-semibold text-[#1F2937] mb-1 flex items-center gap-2">
                <span class="material-symbols-outlined text-[#006c49]">add_circle</span>
                Ajouter un revenu variable
            </h3>
            @php
                $quotaTaux = (int) (auth()->user()->quota_taux ?? 30);
                $reserveTaux = 100 - $quotaTaux;
            @endphp
            <p class="text-xs text-[#6B7280] mb-4">Bonus, prime, freelance, vente... Les <strong>{{ $reserveTaux }}%</strong> sont mis en réserve, les <strong>{{ $quotaTaux }}%</strong> restants sont dépensables ce mois.</p>

            <form method="POST" action="{{ route('revenus.store') }}" x-data="{ montant: '', quota: 0, dispo: 0, taux: {{ $quotaTaux }} }" class="space-y-4">
                @csrf
                <input type="hidden" name="mois"  value="{{ $mois }}" />
                <input type="hidden" name="annee" value="{{ $annee }}" />

                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-semibold text-[#6B7280] mb-1.5 uppercase tracking-wide">Type</label>
                        <select name="type" class="w-full px-3 py-2.5 border border-[#E5E7EB] rounded-lg text-sm focus:outline-none focus:border-[#002452] focus:ring-2 focus:ring-[#002452]/10">
                            <option value="bonus">Bonus / Prime</option>
                            <option value="extra">Gain extra</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-[#6B7280] mb-1.5 uppercase tracking-wide">Date</label>
                        <input type="date" name="date"
                               value="{{ old('date', ($estPeriodeCourante ?? true) ? now()->format('Y-m-d') : $debutPeriode->format('Y-m-d')) }}"
                               min="{{ $debutPeriode->format('Y-m-d') }}"
                               max="{{ $finPeriode->format('Y-m-d') }}"
                               class="w-full px-3 py-2.5 border border-[#E5E7EB] rounded-lg text-sm focus:outline-none focus:border-[#002452] focus:ring-2 focus:ring-[#002452]/10" />
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-[#6B7280] mb-1.5 uppercase tracking-wide">Montant brut ({{ devise() }})</label>
                    <div class="flex items-center gap-2 border border-[#E5E7EB] rounded-lg overflow-hidden focus-within:border-[#002452] focus-within:ring-2 focus-within:ring-blue-100 bg-white">
                        <span class="pl-3 text-xs font-bold text-[#6B7280] whitespace-nowrap select-none">{{ devise() }}</span>
                        <input type="number" name="montant_brut" min="1" step="1"
                               x-model="montant"
                               @input="montant = Math.floor(montant); quota = Math.round(montant * taux / 100); dispo = montant - quota"
                               inputmode="numeric" pattern="[0-9]*"
                               class="flex-1 pr-3 py-2.5 text-sm bg-transparent outline-none"
                               placeholder="Ex: 150 000" />
                    </div>
                </div>

                {{-- Visualisation quota en temps réel --}}
                <div x-show="montant > 0" class="grid grid-cols-2 gap-3 p-3 bg-[#F8FAFC] rounded-lg border border-[#E5E7EB]">
                    <div class="text-center">
                        <p class="text-[10px] font-bold uppercase text-[#006c49] tracking-wide">Dépensable ({{ $quotaTaux }}%)</p>
                        <p class="font-headline font-bold text-sm text-[#006c49]" x-text="window.ecopocheMoney(quota)"></p>
                    </div>
                    <div class="text-center border-l border-[#E5E7EB]">
                        <p class="text-[10px] font-bold uppercase text-[#5b21b6] tracking-wide">Réserve ({{ $reserveTaux }}%)</p>
                        <p class="font-headline font-bold text-sm text-[#5b21b6]" x-text="window.ecopocheMoney(dispo)"></p>
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-[#6B7280] mb-1.5 uppercase tracking-wide">Description (optionnel)</label>
                    <input type="text" name="description" placeholder="Ex: Prime de performance Q1"
                           class="w-full px-3 py-2.5 border border-[#E5E7EB] rounded-lg text-sm focus:outline-none focus:border-[#002452] focus:ring-2 focus:ring-[#002452]/10" />
                </div>

                <button type="submit" class="btn-secondary w-full flex items-center justify-center gap-2">
                    <span class="material-symbols-outlined text-base">add</span>
                    Ajouter ce revenu
                </button>
            </form>
        </div>
        @endif
    </div>

    {{-- ===== COLONNE DROITE : Liste des revenus ===== --}}
    <div class="col-span-12 lg:col-span-5">
        <div class="soft-card overflow-hidden">
            <div class="px-5 py-4 border-b border-[#E5E7EB] bg-white flex justify-between items-center">
                <h3 class="font-headline text-base font-semibold text-[#1F2937]">Revenus de la période</h3>
                <span class="badge-blue">{{ $revenus->count() }} entrée(s)</span>
            </div>

            @if($revenus->isEmpty())
            <div class="p-8 text-center">
                <span class="material-symbols-outlined text-4xl text-[#E5E7EB]">payments</span>
                <p class="text-sm text-[#6B7280] mt-2">Aucun revenu variable sur cette période.</p>
            </div>
            @else
            <div class="divide-y divide-[#E5E7EB]">
                @foreach($revenus as $revenu)
                <div class="p-4" x-data="{ debloquerOpen: false, editing: false }">
                    <div class="flex items-start justify-between gap-3">
                        <div class="flex items-center gap-3 flex-1">
                            <div class="w-9 h-9 rounded-lg {{ $revenu->type === 'bonus' ? 'bg-[#dbeafe]' : 'bg-[#fef3c7]' }} flex items-center justify-center flex-shrink-0">
                                <span class="material-symbols-outlined text-base {{ $revenu->type === 'bonus' ? 'text-[#1d4ed8]' : 'text-[#92400e]' }}">
                                    {{ $revenu->type === 'bonus' ? 'star' : 'bolt' }}
                                </span>
                            </div>
                            <div class="flex-1 min-w-0">
                                <p class="font-semibold text-sm text-[#1F2937] truncate">
                                    {{ $revenu->description ?: ucfirst($revenu->type) }}
                                </p>
                                <p class="text-xs text-[#6B7280]">{{ $revenu->date->translatedFormat('d M Y') }}</p>
                            </div>
                        </div>
                        <div class="text-right flex-shrink-0">
                            <p class="font-bold text-sm text-[#006c49]">+{{ money((int)$revenu->montant_brut) }}</p>
                            @if(!($estPeriodePassee ?? false))
                            <div class="flex items-center justify-end gap-2 mt-0.5">
                                @if(!$revenu->dette_id)
                                <button type="button" @click="editing = !editing" class="text-[10px] text-[#002452] hover:underline">Modifier</button>
                                @endif
                                <form method="POST" action="{{ route('revenus.destroy', $revenu) }}" onsubmit="return confirm('Supprimer ce revenu ?')" class="inline">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="text-[10px] text-[#EF4444] hover:underline">Supprimer</button>
                                </form>
                            </div>
                            @endif
                        </div>
                    </div>

                    @if(!$revenu->dette_id && !($estPeriodePassee ?? false))
                    <div x-show="editing" x-cloak class="mt-3 p-3 bg-[#F8FAFC] border border-[#E5E7EB] rounded-lg">
                        <form method="POST" action="{{ route('revenus.update', $revenu) }}" class="grid grid-cols-2 gap-2">
                            @csrf @method('PUT')
                            <div>
                                <label class="block text-[10px] font-semibold text-[#6B7280] uppercase mb-1">Type</label>
                                <select name="type" class="w-full px-2 py-1.5 border border-[#E5E7EB] rounded-lg text-xs bg-white">
                                    <option value="bonus" @selected($revenu->type === 'bonus')>Bonus</option>
                                    <option value="extra" @selected($revenu->type === 'extra')>Extra</option>
                                </select>
                            </div>
                            <div>
                                <label class="block text-[10px] font-semibold text-[#6B7280] uppercase mb-1">Montant</label>
                                <input type="number" name="montant_brut" value="{{ (int) $revenu->montant_brut }}" min="1" required
                                       class="w-full px-2 py-1.5 border border-[#E5E7EB] rounded-lg text-xs" />
                            </div>
                            <div>
                                <label class="block text-[10px] font-semibold text-[#6B7280] uppercase mb-1">Date</label>
                                <input type="date" name="date" value="{{ $revenu->date->format('Y-m-d') }}" required
                                       class="w-full px-2 py-1.5 border border-[#E5E7EB] rounded-lg text-xs" />
                            </div>
                            <div>
                                <label class="block text-[10px] font-semibold text-[#6B7280] uppercase mb-1">Description</label>
                                <input type="text" name="description" value="{{ $revenu->description }}"
                                       class="w-full px-2 py-1.5 border border-[#E5E7EB] rounded-lg text-xs" />
                            </div>
                            <div class="col-span-2 flex justify-end gap-2">
                                <button type="button" @click="editing = false" class="px-3 py-1 text-xs border border-[#E5E7EB] rounded-lg">Annuler</button>
                                <button type="submit" class="btn-primary text-xs px-3 py-1">Enregistrer</button>
                            </div>
                        </form>
                    </div>
                    @endif

                    @if($revenu->dette_id || $revenu->remboursement_id)
                    <div class="mt-2 ml-12">
                        <span class="text-[10px] bg-[#d1fae5] text-[#065f46] font-bold px-2 py-0.5 rounded-full">
                            100 % dépensable (prêt / emprunt) : {{ number_format((int)$revenu->montant_brut) }}
                        </span>
                    </div>
                    @elseif($revenu->quota_applique)
                    <div class="mt-2 ml-12 flex items-center gap-3 flex-wrap">
                        <span class="text-[10px] bg-[#d1fae5] text-[#065f46] font-bold px-2 py-0.5 rounded-full">
                            Dépensable : {{ money((int)$revenu->montantDepensable()) }}
                        </span>
                        <span class="text-[10px] bg-[#ede9fe] text-[#5b21b6] font-bold px-2 py-0.5 rounded-full">
                            Réserve ({{ 100 - (auth()->user()->quota_taux ?? 30) }}%) : {{ money((int)$revenu->montantReserve()) }}
                        </span>
                        @if(!($estPeriodePassee ?? false) && $revenu->montantReserve() > 0)
                        <button @click="debloquerOpen = !debloquerOpen"
                                class="text-[10px] text-[#002452] font-bold underline hover:text-[#006c49]">
                            Débloquer ({{ money((int)$revenu->montantReserve()) }} dispo) →
                        </button>
                        @endif
                    </div>

                    {{-- Formulaire déblocage --}}
                    <div x-show="debloquerOpen" x-transition class="mt-3 ml-12 p-3 bg-[#faf5ff] border border-[#ede9fe] rounded-lg">
                        <form method="POST" action="{{ route('revenus.debloquer', $revenu) }}" class="space-y-2">
                            @csrf
                            <div class="grid grid-cols-2 gap-2">
                                <div>
                                    <label class="text-[10px] font-bold text-[#6B7280] uppercase">Montant à débloquer</label>
                                    <input type="number" name="montant" min="1" step="1"
                                           max="{{ (int) $revenu->montantReserve() }}"
                                           inputmode="numeric" pattern="[0-9]*"
                                           placeholder="Ex: 5 000"
                                           class="w-full px-2 py-1.5 border border-[#ede9fe] rounded text-xs focus:outline-none focus:border-[#6366F1]" />
                                </div>
                                <div>
                                    <label class="text-[10px] font-bold text-[#6B7280] uppercase">Justification</label>
                                    <input type="text" name="justification" minlength="10" placeholder="Raison..."
                                           class="w-full px-2 py-1.5 border border-[#ede9fe] rounded text-xs focus:outline-none focus:border-[#6366F1]" />
                                </div>
                            </div>
                            <button type="submit" class="text-xs bg-[#6366F1] text-white px-3 py-1.5 rounded font-semibold hover:bg-[#4f46e5] transition-colors">
                                Confirmer le déblocage
                            </button>
                        </form>
                    </div>
                    @endif
                </div>
                @endforeach
            </div>
            @endif
        </div>
    </div>
</div>

</x-layouts.app>
