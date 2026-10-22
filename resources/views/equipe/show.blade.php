@extends('layouts.app')
@section('titre', $utilisateur->nomComplet())
@section('contenu')
    @php
        $barre = fn (?int $pct) => $pct === null ? 0 : min(100, $pct);
        $couleur = fn (?int $pct, ?bool $atteindra) => $pct >= 100 ? 'bg-success' : ($atteindra ? 'bg-primary' : 'bg-warning');
    @endphp
    <div class="entete-page">
        <div><h1>{{ $utilisateur->nomComplet() }}</h1>
            <div class="text-doux">{{ $utilisateur->role?->nom }}{{ $utilisateur->email ? ' · '.$utilisateur->email : '' }}{{ $utilisateur->telephone ? ' · '.numero_affiche($utilisateur->telephone) : '' }}
                {{ $utilisateur->actif ? '' : ' · compte désactivé' }}</div></div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('utilisateurs.edit', $utilisateur) }}" class="btn btn-outline-primary"><i class="bi bi-pencil me-1"></i>Modifier</a>
            <a href="{{ route('equipe.index') }}" class="btn btn-primary"><i class="bi bi-arrow-left me-1"></i>Retour à l'équipe</a>
        </div>
    </div>

    <form class="d-flex flex-wrap align-items-center gap-2 mb-3">
        <label for="mois" class="form-label mb-0">Mois</label>
        <select name="mois" id="mois" class="form-select" style="width:auto" onchange="this.form.submit()">
            @foreach ($choixMois as $m)
                <option value="{{ $m->format('Y-m') }}" @selected($m->format('Y-m') === $mois->format('Y-m'))>{{ ucfirst($m->translatedFormat('F Y')) }}{{ $m->isCurrentMonth() ? ' (en cours)' : '' }}</option>
            @endforeach
        </select>
    </form>

    <div class="row g-3 mb-3">
        <div class="col-6 col-md-3"><div class="bloc kpi h-100"><div class="etiquette">Ventes du mois</div><div class="valeur">{{ $objectif['nb_ventes'] }}</div>
            <div class="small text-doux montant">{{ gnf($objectif['realise']) }}</div></div></div>
        <div class="col-6 col-md-3"><div class="bloc kpi h-100"><div class="etiquette">Commission du mois</div><div class="valeur montant">{{ gnf($objectif['commission']) }}</div>
            <div class="small text-doux">{{ $utilisateur->commission_pct ? rtrim(rtrim(number_format($utilisateur->commission_pct, 2, ',', ''), '0'), ',').' % du CA HT' : 'Aucun taux fixé' }}</div></div></div>
        <div class="col-6 col-md-3"><div class="bloc kpi h-100"><div class="etiquette">Avances en cours</div><div class="valeur montant {{ $avancesEnCours->sum('montant') ? 'text-danger' : '' }}">{{ gnf($avancesEnCours->sum('montant')) }}</div>
            <div class="small text-doux">{{ $salaire ? 'sur un salaire de '.gnf($salaire->montant) : 'salaire non déclaré en charge fixe' }}</div></div></div>
        <div class="col-6 col-md-3"><div class="bloc kpi h-100"><div class="etiquette">Pointages du mois</div><div class="valeur">{{ $pointages->count() }}</div>
            <div class="small text-doux">{{ \App\Models\Pointage::duree($pointages->sum->minutes()) }} travaillées</div></div></div>
    </div>

    @if ($objectif['objectif'])
        <div class="bloc mb-3">
            <div class="bloc-entete"><h2 class="mb-0"><i class="bi bi-bullseye me-1"></i>Objectif de {{ $mois->translatedFormat('F') }}</h2></div>
            <div class="bloc-corps">
                <div class="d-flex justify-content-between align-items-baseline flex-wrap gap-1">
                    <span class="fs-4 fw-bold montant">{{ gnf($objectif['realise']) }}</span>
                    <span class="text-doux">sur {{ gnf($objectif['objectif']) }}</span>
                </div>
                <div class="progress my-2" style="height:12px" role="progressbar" aria-label="Progression de l'objectif" aria-valuenow="{{ $objectif['pct'] }}" aria-valuemin="0" aria-valuemax="100">
                    <div class="progress-bar {{ $couleur($objectif['pct'], $objectif['atteindra']) }}" style="width: {{ $barre($objectif['pct']) }}%"></div>
                </div>
                <div class="fw-semibold">{{ $objectif['pct'] }} % atteint</div>
            </div>
        </div>
    @endif

    <div class="row g-3">
        <div class="col-lg-6">
            <div class="bloc mb-3">
                <div class="bloc-entete"><h2 class="mb-0">Avances sur salaire en cours</h2>
                    @can('depenses.gerer')<a href="{{ route('depenses.index') }}" class="small">Gérer les avances</a>@endcan</div>
                <div class="bloc-corps">
                    @forelse ($avancesEnCours as $a)
                        <div class="d-flex justify-content-between align-items-center gap-2 py-2 border-bottom">
                            <div class="min-w-0"><span class="fw-semibold">{{ $a->created_at->format('d/m/Y') }}</span>
                                @if ($a->motif)<div class="small text-doux">{{ $a->motif }}</div>@endif</div>
                            <span class="montant text-nowrap">{{ gnf($a->montant) }}</span>
                        </div>
                    @empty
                        <p class="small text-doux mb-0">Aucune avance en cours.</p>
                    @endforelse
                </div>
            </div>
            <div class="bloc">
                <div class="bloc-entete"><h2 class="mb-0">Avances retenues (historique)</h2></div>
                <div class="bloc-corps">
                    @forelse ($avancesHistorique as $a)
                        <div class="d-flex justify-content-between align-items-center gap-2 py-2 border-bottom">
                            <div class="min-w-0"><span class="fw-semibold">{{ $a->created_at->format('d/m/Y') }}</span>
                                <div class="small text-doux">retenue le {{ $a->retenue?->date_depense?->format('d/m/Y') }}</div></div>
                            <span class="montant text-nowrap">{{ gnf($a->montant) }}</span>
                        </div>
                    @empty
                        <p class="small text-doux mb-0">Aucune avance retenue pour l'instant.</p>
                    @endforelse
                </div>
            </div>
        </div>
        <div class="col-lg-6">
            <div class="bloc mb-3">
                <div class="bloc-entete"><h2 class="mb-0">Commissions versées</h2>
                    @can('utilisateurs.gerer')<a href="{{ route('commissions.index') }}" class="small">Verser une commission</a>@endcan</div>
                <div class="bloc-corps">
                    @forelse ($commissions as $c)
                        <div class="d-flex justify-content-between align-items-center gap-2 py-2 border-bottom">
                            <div class="min-w-0"><span class="fw-semibold">{{ ucfirst($c->mois->translatedFormat('F Y')) }}</span>
                                <div class="small text-doux">{{ libelle_mode($c->mode) }}{{ $c->reference ? ' · '.$c->reference : '' }}</div></div>
                            <span class="montant text-nowrap">{{ gnf($c->montant) }}</span>
                        </div>
                    @empty
                        <p class="small text-doux mb-0">Aucune commission versée pour l'instant.</p>
                    @endforelse
                </div>
            </div>
            <div class="bloc">
                <div class="bloc-entete"><h2 class="mb-0">Pointages de {{ $mois->translatedFormat('F') }}</h2></div>
                <div class="table-responsive"><table class="table table-sm mb-0 align-middle">
                    <thead><tr><th>Date</th><th>Arrivée</th><th>Départ</th><th class="text-end">Durée</th></tr></thead>
                    <tbody>
                    @forelse ($pointages as $p)
                        <tr class="{{ $p->oubli() ? 'table-warning' : '' }}">
                            <td>{{ $p->arrivee->format('d/m/Y') }}</td><td>{{ $p->arrivee->format('H:i') }}</td>
                            <td>{{ $p->depart?->format('H:i') ?? ($p->oubli() ? 'non pointé' : 'en cours') }}</td>
                            <td class="text-end">{{ \App\Models\Pointage::duree($p->minutes()) }}</td></tr>
                    @empty
                        <tr><td colspan="4" class="vide">Aucun pointage ce mois-ci.</td></tr>
                    @endforelse
                    </tbody>
                </table></div>
            </div>
        </div>
    </div>
@endsection
