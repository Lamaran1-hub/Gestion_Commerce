@extends('layouts.app')
@section('titre', 'Consignes (emballages)')
@section('contenu')
    <div class="entete-page">
        <div><h1>Consignes (emballages)</h1>
            <div class="text-doux">Casiers, bouteilles, bouteilles de gaz : la consigne payée est rendue quand le client rapporte les vides.</div>
            <div class="small mt-1">Consigne détenue : <strong class="montant" id="consigneDetenue">{{ gnf($consigneDetenue) }}</strong>
                · Chez les clients : <strong>{{ $chez->sum('chez_client') }}</strong> emballage(s), dont <strong>{{ $chez->sum('pretes') }}</strong> prêté(s) sans consigne</div></div>
        <a href="{{ route('aide.index') }}#guide-consignes" class="btn btn-light"><i class="bi bi-question-circle me-1"></i>Aide</a>
    </div>

    @if ($actifs->isEmpty())
        <div class="alert alert-info">Créez d'abord vos types d'emballage (ex. : « Casier 24 bouteilles », « Bouteille de gaz 12 kg ») avec le montant de la consigne,
            puis liez-les aux produits concernés depuis la fiche produit.</div>
    @endif

    <div class="row g-3">
        @can('ventes.creer')
        @if ($actifs->isNotEmpty())
        <div class="col-lg-4">
            <form method="post" action="{{ route('consignes.retour') }}" class="bloc bloc-corps" id="formRetour"
                  data-confirmer="Enregistrer le retour de ces emballages ?" data-confirmer-titre="Vides rapportés" data-confirmer-bouton="Oui, enregistrer">
                @csrf
                <h2 class="h6"><i class="bi bi-arrow-return-left me-1"></i>Vides rapportés</h2>
                <label class="form-label small" for="retour_client">Client</label>
                <select name="client_id" id="retour_client" class="form-select mb-2">
                    <option value="">Client de passage</option>
                    @foreach ($clients as $cl)<option value="{{ $cl->id }}" @selected(old('client_id', $choixClient) == $cl->id)>{{ $cl->nomComplet() }}{{ $cl->telephone ? ' — '.$cl->telephone : '' }}</option>@endforeach
                </select>
                <div class="row g-2">
                    <div class="col-7"><label class="form-label small mb-1" for="retour_emballage">Emballage</label>
                        <select name="emballage_id" id="retour_emballage" class="form-select" required>
                            @foreach ($actifs as $e)<option value="{{ $e->id }}" @selected(old('emballage_id', $choixEmballage) == $e->id)>{{ $e->nom }} ({{ gnf($e->consigne) }})</option>@endforeach
                        </select></div>
                    <div class="col-5"><label class="form-label small mb-1" for="retour_quantite">Nombre</label>
                        <input type="number" min="1" name="quantite" id="retour_quantite" value="{{ old('quantite', 1) }}" class="form-control text-end" required></div>
                    <div class="col-12"><label class="form-label small mb-1" for="retour_mode">Consigne rendue en</label>
                        <select name="mode" id="retour_mode" class="form-select">
                            @foreach (config('gestion.modes_paiement') as $cle => $libelle)<option value="{{ $cle }}" @selected(old('mode', 'especes') === $cle)>{{ $libelle }}</option>@endforeach
                        </select></div>
                </div>
                <div class="form-text">Les emballages prêtés sont repris d'abord (rien à rendre), puis ceux dont la consigne a été payée : elle est rendue et sort de la caisse.</div>
                <button class="btn btn-primary w-100 mt-3"><i class="bi bi-arrow-return-left me-1"></i>Enregistrer le retour</button>
            </form>

            @if ($chez->isNotEmpty())
            <details class="bloc mt-3" @if (old('_garde')) open @endif>
                <summary class="bloc-entete" style="cursor:pointer"><h2 class="h6 mb-0"><i class="bi bi-x-octagon me-1"></i>Emballage gardé ou cassé</h2></summary>
                <form method="post" action="{{ route('consignes.garde') }}" class="bloc-corps" id="formGarde"
                      data-confirmer="Le client garde ou a cassé ces emballages : ils ne reviendront pas." data-confirmer-titre="Emballage gardé ou cassé" data-confirmer-bouton="Oui, enregistrer">
                    @csrf
                    <input type="hidden" name="_garde" value="1">
                    <label class="form-label small" for="garde_client">Client</label>
                    <select name="client_id" id="garde_client" class="form-select mb-2" required>
                        <option value="">Choisir…</option>
                        @foreach ($clientsChez as $cl)<option value="{{ $cl->id }}" @selected(old('client_id') == $cl->id)>{{ $cl->nomComplet() }}</option>@endforeach
                    </select>
                    <div class="row g-2">
                        <div class="col-7"><select name="emballage_id" class="form-select" aria-label="Emballage" required>
                            @foreach ($actifs as $e)<option value="{{ $e->id }}">{{ $e->nom }}</option>@endforeach
                        </select></div>
                        <div class="col-5"><input type="number" min="1" name="quantite" value="1" class="form-control text-end" aria-label="Nombre" required></div>
                        <div class="col-12"><select name="mode" class="form-select" aria-label="Payé en">
                            @foreach (config('gestion.modes_paiement') as $cle => $libelle)<option value="{{ $cle }}">{{ $libelle }}</option>@endforeach
                        </select></div>
                    </div>
                    <div class="form-text">Emballages prêtés : le client paie leur consigne maintenant. Emballages déjà consignés : la consigne est gardée, rien n'est rendu.</div>
                    <button class="btn btn-outline-danger w-100 mt-3">Enregistrer</button>
                </form>
            </details>
            @endif
        </div>
        @endif
        @endcan

        <div class="{{ auth()->user()->aPermission('ventes.creer') && $actifs->isNotEmpty() ? 'col-lg-8' : 'col-12' }}">
            <div class="bloc" id="chezLesClients">
                <div class="bloc-entete"><h2 class="mb-0">Emballages chez les clients</h2></div>
                <div class="table-responsive">
                    <table class="table mb-0 align-middle">
                        <thead><tr><th>Client</th><th>Emballage</th><th class="text-end">Chez lui</th><th class="text-end d-none d-sm-table-cell">Consigne versée</th><th></th></tr></thead>
                        <tbody>
                        @forelse ($chez as $r)
                            @php
                                $cl = $clientsChez[$r->client_id] ?? null;
                            @endphp
                            <tr>
                                <td>@if ($cl)<a href="{{ route('clients.show', $cl) }}">{{ $cl->nomComplet() }}</a>@endif</td>
                                <td>{{ $parEmballage[$r->emballage_id]?->nom }}</td>
                                <td class="text-end text-nowrap"><strong>{{ $r->chez_client }}</strong>
                                    @if ($r->pretes)<div class="small text-warning-emphasis">dont {{ $r->pretes }} prêté(s)</div>@endif
                                    <div class="small text-doux d-sm-none montant">{{ gnf($r->depot) }}</div></td>
                                <td class="text-end montant text-nowrap d-none d-sm-table-cell">{{ gnf($r->depot) }}</td>
                                <td class="text-end">@can('ventes.creer')<a href="{{ route('consignes.index', ['client' => $r->client_id, 'emballage' => $r->emballage_id]) }}#formRetour" class="btn btn-sm btn-light" title="Vides rapportés"><i class="bi bi-arrow-return-left"></i><span class="visually-hidden">Vides rapportés</span></a>@endcan</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="vide"><i class="bi bi-recycle"></i>Aucun emballage chez les clients.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="bloc mt-3">
                <div class="bloc-entete"><h2 class="mb-0">Derniers mouvements</h2></div>
                <div class="bloc-corps">
                    @forelse ($mouvements as $m)
                        <div class="d-flex justify-content-between gap-2 py-2 border-bottom small">
                            <div><strong>{{ abs($m->quantite) }} {{ $m->emballage?->nom }}</strong> — {{ $m->libelle() }}
                                <div class="text-doux">{{ $m->date_mouvement->format('d/m/Y H:i') }}{{ $m->client ? ' · '.$m->client->nomComplet() : '' }}{{ $m->vente ? ' · '.$m->vente->numero : '' }}{{ $m->auteur ? ' · '.$m->auteur->prenom : '' }}</div></div>
                            @if ($m->montant)<strong class="montant text-nowrap {{ $m->montant > 0 ? 'text-success' : '' }}">{{ $m->montant > 0 ? '+ ' : '− ' }}{{ gnf(abs($m->montant)) }}</strong>@endif
                        </div>
                    @empty
                        <div class="text-doux small">Aucun mouvement pour l'instant.</div>
                    @endforelse
                </div>
            </div>

            <div class="bloc mt-3" id="emballages">
                <div class="bloc-entete"><h2 class="mb-0">Types d'emballage</h2></div>
                <div class="bloc-corps">
                    @foreach ($emballages as $e)
                        @can('produits.gerer')
                            <form method="post" action="{{ route('emballages.update', $e) }}" class="row g-2 align-items-center py-2 border-bottom" data-sans-confirmation>
                                @csrf @method('put')
                                <div class="col-12 col-sm-5"><input name="nom" value="{{ $e->nom }}" maxlength="80" class="form-control form-control-sm" aria-label="Nom de l'emballage" required></div>
                                <div class="col-6 col-sm-3"><input name="consigne" value="{{ $e->consigne }}" data-montant inputmode="numeric" class="form-control form-control-sm text-end" aria-label="Consigne" required></div>
                                <div class="col-3 col-sm-2"><div class="form-check form-switch mb-0"><input type="checkbox" name="actif" value="1" class="form-check-input" id="actif{{ $e->id }}" @checked($e->actif)><label class="form-check-label small" for="actif{{ $e->id }}">Actif</label></div></div>
                                <div class="col-3 col-sm-2 text-end"><button class="btn btn-sm btn-light" title="Enregistrer"><i class="bi bi-check-lg"></i><span class="visually-hidden">Enregistrer</span></button></div>
                            </form>
                        @else
                            <div class="d-flex justify-content-between py-2 border-bottom"><span>{{ $e->nom }}@unless ($e->actif) <span class="text-doux small">(inactif)</span>@endunless</span><strong class="montant">{{ gnf($e->consigne) }}</strong></div>
                        @endcan
                    @endforeach
                    @can('produits.gerer')
                        <form method="post" action="{{ route('emballages.store') }}" class="row g-2 align-items-end mt-2" id="formEmballage" data-sans-confirmation>
                            @csrf
                            <div class="col-12 col-sm-5"><label class="form-label small mb-1" for="emballage_nom">Nouvel emballage</label>
                                <input name="nom" id="emballage_nom" value="{{ old('nom') }}" maxlength="80" class="form-control" placeholder="Ex. : Casier 24 bouteilles" required></div>
                            <div class="col-7 col-sm-4"><label class="form-label small mb-1" for="emballage_consigne">Consigne (GNF)</label>
                                <input name="consigne" id="emballage_consigne" value="{{ old('consigne') }}" data-montant inputmode="numeric" class="form-control text-end" placeholder="Ex. : 20 000" required></div>
                            <div class="col-5 col-sm-3"><button class="btn btn-outline-primary w-100"><i class="bi bi-plus-lg me-1"></i>Ajouter</button></div>
                        </form>
                    @endcan
                </div>
            </div>
        </div>
    </div>
@endsection
