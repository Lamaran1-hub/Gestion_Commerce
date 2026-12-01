@extends('layouts.app')
@section('titre', $c->nom)
@section('contenu')
    <div class="entete-page">
        <div><h1>{{ $c->numero }} — {{ $c->nom }}</h1>
            <div class="text-doux">{{ $c->client->nomComplet() }}{{ $c->adresse ? ' · '.$c->adresse : '' }} · <span class="etat etat-ok">{{ $c->libelleStatut() }}</span></div></div>
    </div>
    <div class="row g-3 mb-4">
        <div class="col-md-4"><div class="bloc bloc-corps"><div class="text-doux small">Montant du marché</div><div class="fs-4 fw-bold montant">{{ gnf($c->montant_marche) }}</div></div></div>
        <div class="col-md-4"><div class="bloc bloc-corps"><div class="text-doux small">Valorisé (situations enregistrées)</div><div class="fs-4 fw-bold montant">{{ gnf($c->totalFacture()) }}</div></div></div>
        <div class="col-md-4"><div class="bloc bloc-corps">
            <div class="text-doux small">Avancement</div>
            <div class="progress mt-1 mb-1" style="height:10px" role="progressbar" aria-valuenow="{{ $c->avancementActuel() }}" aria-valuemin="0" aria-valuemax="100">
                <div class="progress-bar" style="width:{{ $c->avancementActuel() }}%"></div></div>
            <div class="fw-bold">{{ $c->avancementActuel() }} %</div></div></div>
    </div>
    @if ($c->description)<div class="bloc bloc-corps mb-3">{{ $c->description }}</div>@endif

    <div class="row g-4">
        <div class="col-lg-8">
            <div class="bloc"><table class="table mb-0">
                <thead><tr><th>Situation</th><th>Date</th><th class="text-end">Avancement</th><th class="text-end">Montant</th><th></th></tr></thead>
                <tbody>
                @forelse ($c->situations as $s)
                    <tr><td>N° {{ $s->numero_situation }}</td><td>{{ $s->date->format('d/m/Y') }}</td>
                        <td class="text-end">{{ $s->avancement_pct }} %</td><td class="text-end montant">{{ gnf($s->montant_situation) }}</td>
                        <td>@if ($s->vente_id)<a href="{{ route('ventes.show', $s->vente_id) }}" class="small">Facturée ({{ $s->vente->numero }})</a>
                            @else
                                @can('ventes.creer')
                                    <button type="button" class="btn btn-sm btn-primary" data-bs-toggle="collapse" data-bs-target="#facturer{{ $s->id }}">Facturer</button>
                                @endcan
                            @endif</td></tr>
                    @if (! $s->vente_id)
                        @can('ventes.creer')
                            <tr class="collapse" id="facturer{{ $s->id }}"><td colspan="5">
                                <form method="post" action="{{ route('situations.facturer', $s) }}" class="row g-2 py-2"
                                      data-confirmer="Facturer la situation n°{{ $s->numero_situation }} ({{ gnf($s->montant_situation) }}) ?">
                                    @csrf
                                    <div class="col-md-4"><label class="form-label small mb-1" for="produit_id{{ $s->id }}">Prestation facturée</label>
                                        <select name="produit_id" id="produit_id{{ $s->id }}" class="form-select form-select-sm" required>
                                            @foreach ($produits as $p)<option value="{{ $p->id }}">{{ $p->designation }}</option>@endforeach</select></div>
                                    <div class="col-md-3"><label class="form-label small mb-1" for="mode{{ $s->id }}">Paiement</label>
                                        <select name="mode" id="mode{{ $s->id }}" class="form-select form-select-sm">
                                            @foreach (config('gestion.modes_paiement') as $k => $lib)<option value="{{ $k }}">{{ $lib }}</option>@endforeach</select></div>
                                    <div class="col-md-3"><label class="form-label small mb-1" for="montant_recu{{ $s->id }}">Montant reçu</label>
                                        <input name="montant_recu" id="montant_recu{{ $s->id }}" data-montant inputmode="numeric" class="form-control form-control-sm" placeholder="{{ gnf($s->montant_situation, false) }} (ou 0 = crédit)"></div>
                                    <div class="col-md-2 d-flex align-items-end"><button class="btn btn-sm btn-primary w-100">Valider</button></div>
                                    <div class="col-12 form-text">Le client paie en plusieurs fois ? Établissez un échéancier depuis la vente, une fois créée.</div>
                                </form>
                            </td></tr>
                        @endcan
                    @endif
                @empty
                    <tr><td colspan="5" class="vide">Aucune situation enregistrée.</td></tr>
                @endforelse
                </tbody>
            </table></div>
        </div>
        <div class="col-lg-4">
            @can('ventes.creer')
                <div class="bloc bloc-corps">
                    <h2 class="h6 mb-2">Nouvelle situation</h2>
                    <form method="post" action="{{ route('chantiers.situations.store', $c) }}" class="row g-2" data-sans-confirmation>
                        @csrf
                        <div class="col-12"><label class="form-label small mb-1" for="avancement_pct">Avancement cumulé (%)</label>
                            <input type="number" step="0.01" min="0.01" max="100" name="avancement_pct" id="avancement_pct" class="form-control form-control-sm" required
                                placeholder="actuellement {{ $c->avancementActuel() }} %"></div>
                        <div class="col-12"><label class="form-label small mb-1" for="date">Date</label>
                            <input type="date" name="date" id="date" value="{{ now()->toDateString() }}" max="{{ now()->toDateString() }}" class="form-control form-control-sm" required></div>
                        <div class="col-12 d-grid"><button class="btn btn-sm btn-primary">Enregistrer la situation</button></div>
                    </form>
                </div>
            @endcan
        </div>
    </div>
@endsection
