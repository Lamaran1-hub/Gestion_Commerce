@extends('layouts.app')
@section('titre', 'Tableau de bord')
@section('contenu')
    @php
        // Les rappels du jour sont regroupés dans une liste compacte : sur téléphone, les chiffres restent visibles sans défiler
        $aFaire = trim(view('partials.a-faire', compact('chargesAPayer', 'caissesASurveiller', 'aPointer', 'aCompter'))->render());
        $nbAFaire = substr_count($aFaire, 'role="status"');
    @endphp
    <div class="entete-page">
        <h1>Tableau de bord</h1>
        <div class="btn-group choix-periode" role="group" aria-label="Période">
            @foreach ($periodes as $cle => $libelle)
                <a href="{{ route('dashboard', ['periode' => $cle] + ($reseau ? ['portee' => $portee] : [])) }}" class="btn btn-sm {{ $periode === $cle ? 'btn-primary' : 'btn-outline-primary' }}" @if ($periode === $cle) aria-current="page" @endif>
                    <span class="d-sm-none">{{ str_replace('7 derniers jours', '7 jours', $libelle) }}</span><span class="d-none d-sm-inline">{{ $libelle }}</span></a>
            @endforeach
        </div>
    </div>
    @if ($reseau)
        <form method="get" class="bloc bloc-corps d-flex flex-wrap align-items-center gap-2 mb-3">
            <input type="hidden" name="periode" value="{{ $periode }}">
            <label class="form-label mb-0 small text-doux" for="portee_select">Portée du tableau de bord</label>
            <select name="portee" id="portee_select" class="form-select form-select-sm" style="width:auto" onchange="this.form.submit()">
                <option value="boutique" @selected($portee === 'boutique')>Cette boutique</option>
                <option value="reseau" @selected($portee === 'reseau')>Tout le réseau</option>
            </select>
        </form>
    @endif
    @include('partials.demarrage')

    @if ($nbAFaire)
        <section class="bloc a-faire mb-3 {{ $nbAFaire > 3 ? 'replie' : '' }}" id="aFaire" aria-labelledby="titreAFaire">
            <div class="bloc-entete">
                <h2 class="mb-0" id="titreAFaire"><i class="bi bi-list-check me-1"></i>À faire <span class="badge rounded-pill text-bg-warning">{{ $nbAFaire }}</span></h2>
            </div>
            <div class="a-faire-liste">{!! $aFaire !!}</div>
            @if ($nbAFaire > 3)
                <button type="button" class="btn btn-link btn-sm w-100 a-faire-plus" aria-expanded="false"
                    onclick="const b = this.closest('.a-faire'); b.classList.toggle('replie'); this.setAttribute('aria-expanded', !b.classList.contains('replie'));">
                    <span class="si-replie">{{ $nbAFaire === 4 ? "Voir l'autre rappel" : 'Voir les '.($nbAFaire - 3).' autres rappels' }} <i class="bi bi-chevron-down"></i></span>
                    <span class="si-deplie">Réduire <i class="bi bi-chevron-up"></i></span>
                </button>
            @endif
        </section>
    @endif

    @php
        $voirMarge = auth()->user()->aPermission('produits.prix_achat');
    @endphp
    <div class="row g-3 mb-3">
        <div class="col-lg-5">
            <div class="kpi-principal d-flex flex-column justify-content-between">
                <div>
                    <div class="etiquette">Ventes du jour</div>
                    <div class="valeur montant">{{ gnf($jour['ca']) }}</div>
                </div>
                <div class="d-flex flex-wrap gap-4 mt-3">
                    <div><div class="etiquette small">Tickets</div><div class="fw-bold fs-5">{{ $jour['nb_ventes'] }}</div></div>
                    @if ($voirMarge)
                        <div><div class="etiquette small">Bénéfice du jour</div>
                            <div class="fw-bold fs-5 montant {{ $jour['benefice'] < 0 ? 'text-danger' : '' }}">{{ gnf($jour['benefice']) }}</div></div>
                    @endif
                    <div><div class="etiquette small">Crédits à encaisser</div>
                        <div class="fw-bold fs-5 montant"><a href="{{ route('credits.index') }}" class="text-reset">{{ gnf($i['credits']) }}</a></div></div>
                </div>
            </div>
        </div>
        <div class="col-lg-7">
            <div class="bloc h-100">
                <div class="bloc-entete"><h2 class="mb-0">Ventes des 7 derniers jours</h2></div>
                <div class="bloc-corps">
                    @php
                        $maxJour = max(1, collect($septJours)->max('total'));
                    @endphp
                    <div class="barres-jours">
                        @foreach ($septJours as $j)
                            <div class="barre-jour" title="{{ ucfirst($j['label']) }} : {{ gnf($j['total']) }}">
                                <span style="height: {{ round($j['total'] / $maxJour * 64) }}px"></span>
                                <div class="jour">{{ ucfirst($j['label']) }}</div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-lg-5">
            <div class="kpi-principal d-flex flex-column justify-content-between">
                <div>
                    <div class="etiquette">Chiffre d'affaires · {{ strtolower($periodes[$periode]) }}</div>
                    <div class="valeur montant">{{ gnf($i['ca']) }}</div>
                </div>
                <div class="d-flex flex-wrap gap-4 mt-3">
                    <div><div class="etiquette small">Ventes</div><div class="fw-bold fs-5">{{ $i['nb_ventes'] }}</div></div>
                    <div><div class="etiquette small">Panier moyen</div><div class="fw-bold fs-5 montant">{{ gnf($i['panier_moyen']) }}</div></div>
                    <div><div class="etiquette small">Encaissé</div><div class="fw-bold fs-5 montant">{{ gnf($i['encaisse']) }}</div></div>
                </div>
            </div>
        </div>
        <div class="col-lg-7">
            <div class="bloc h-100">
                <div class="row g-0 h-100">
                    <div class="col-6 border-end">
                        @if ($voirMarge)
                            <div class="kpi"><div class="etiquette">Marge brute</div><div class="valeur montant">{{ gnf($i['marge']) }}</div></div>
                        @endif
                        <div class="kpi"><div class="etiquette">Dépenses</div><div class="valeur montant">{{ gnf($i['depenses']) }}</div></div>
                        @if ($voirMarge)
                            <div class="kpi"><div class="etiquette">Bénéfice (marge − dépenses)</div>
                                <div class="valeur montant {{ $i['benefice'] < 0 ? 'text-danger' : '' }}">{{ gnf($i['benefice']) }}</div></div>
                        @endif
                    </div>
                    <div class="col-6">
                        <div class="kpi"><div class="etiquette">Crédits clients à encaisser</div>
                            <div class="valeur montant"><a href="{{ route('credits.index') }}" class="text-reset">{{ gnf($i['credits']) }}</a></div></div>
                        @if ($voirMarge)
                            <div class="kpi"><div class="etiquette">Valeur du stock (prix d'achat)</div><div class="valeur montant">{{ gnf($i['valeur_stock']) }}</div></div>
                        @endif
                        <div class="kpi"><div class="etiquette">Clients enregistrés</div><div class="valeur">{{ $i['nb_clients'] }}</div></div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    @include('partials.objectifs')

    <div class="row g-3 mb-3">
        <div class="col-xl-8">
            <div class="bloc h-100">
                <div class="bloc-entete"><h2 class="mb-0">Ventes des 12 derniers mois</h2></div>
                <div class="bloc-corps"><canvas id="graphVentes" height="110" aria-label="Graphique des ventes mensuelles"></canvas></div>
            </div>
        </div>
        <div class="col-xl-4">
            <div class="bloc h-100">
                <div class="bloc-entete"><h2 class="mb-0">Encaissements par mode</h2></div>
                <div class="bloc-corps">
                    @php
                        $totalModes = max(1, (int) collect($parMode)->sum());
                    @endphp
                    @forelse ($parMode as $mode => $total)
                        <div class="repartition">
                            <div class="d-flex justify-content-between gap-2"><span>{{ libelle_mode($mode) }}</span>
                                <span><span class="fw-semibold montant">{{ gnf($total) }}</span> <span class="text-doux small">{{ round($total / $totalModes * 100) }} %</span></span></div>
                            <div class="repartition-barre" aria-hidden="true"><span style="width: {{ round($total / $totalModes * 100, 1) }}%"></span></div>
                        </div>
                    @empty
                        <p class="text-doux mb-0">Aucun encaissement sur la période.</p>
                    @endforelse
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-xl-4">
            <div class="bloc h-100">
                <div class="bloc-entete"><h2 class="mb-0">Meilleures ventes</h2></div>
                <table class="table">
                    <tbody>
                    @forelse ($topProduits as $p)
                        <tr><td>{{ $p->designation }}<div class="small text-doux">{{ qte($p->quantite) }} vendu(s)</div></td>
                            <td class="text-end montant fw-semibold">{{ gnf($p->total) }}</td></tr>
                    @empty
                        <tr><td class="vide">Aucune vente sur la période.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        <div class="col-xl-4">
            <div class="bloc h-100">
                <div class="bloc-entete">
                    <h2 class="mb-0">Stock à surveiller</h2>
                    @if ($nbAlertes)<span class="badge rounded-pill text-bg-warning">{{ $nbAlertes }}</span>@endif
                </div>
                <table class="table">
                    <tbody>
                    @forelse ($alertes as $p)
                        <tr><td><a href="{{ route('produits.show', $p) }}" class="text-reset">{{ $p->designation }}</a></td>
                            <td class="text-end"><span class="etat etat-{{ $p->etatStock() }}">{{ qte($p->stock) }} {{ $p->unite }}</span></td></tr>
                    @empty
                        <tr><td class="vide"><i class="bi bi-check2-circle"></i>Tous les produits sont au-dessus du seuil.</td></tr>
                    @endforelse
                    </tbody>
                </table>
                @if ($nbAlertes)
                    <div class="bloc-pied">
                        <a href="{{ route('produits.index', ['etat_stock' => 'bas']) }}" class="btn btn-sm btn-light">Voir les {{ $nbAlertes }}</a>
                        @can('approvisionnements.gerer')<a href="{{ route('stock.a-commander') }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-cart-check me-1"></i>Quoi commander ?</a>@endcan
                    </div>
                @endif
            </div>
        </div>
        <div class="col-xl-4">
            <div class="bloc h-100">
                <div class="bloc-entete"><h2 class="mb-0">Dernières ventes</h2><a href="{{ route('ventes.index') }}" class="small">Tout voir</a></div>
                <table class="table table-hover">
                    <tbody>
                    @forelse ($dernieresVentes as $v)
                        <tr><td><a href="{{ route('ventes.show', $v) }}" class="text-reset fw-semibold">{{ $v->numero }}</a>
                                <div class="small text-doux">{{ $v->client?->nomComplet() ?? 'Client comptoir' }} · {{ $v->date_vente->format('d/m H:i') }}</div></td>
                            <td class="text-end montant">{{ gnf($v->total_ttc) }}<div>@include('partials.etat-vente', ['vente' => $v])</div></td></tr>
                    @empty
                        <tr><td class="vide">Aucune vente pour l'instant. <a href="{{ route('ventes.create') }}">Enregistrer la première</a></td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endsection
@push('scripts')
<script src="{{ asset('vendor/chartjs/chart.umd.js') }}"></script>
<script>
    const donnees = @json($graphique);
    const marque = getComputedStyle(document.documentElement).getPropertyValue('--marque').trim() || '#1F6F54';
    new Chart(document.getElementById('graphVentes'), {
        type: 'bar',
        data: { labels: donnees.map(d => d.label), datasets: [{ label: "Chiffre d'affaires", data: donnees.map(d => d.total), backgroundColor: marque, borderRadius: 6 }] },
        options: {
            plugins: { legend: { display: false }, tooltip: { callbacks: { label: c => gnf(c.raw) } } },
            scales: { y: { ticks: { callback: v => v >= 1e6 ? (v / 1e6).toLocaleString('fr-FR') + ' M' : v.toLocaleString('fr-FR') } }, x: { grid: { display: false } } }
        }
    });
</script>
@endpush
