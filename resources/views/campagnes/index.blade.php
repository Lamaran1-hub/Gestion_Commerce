@extends('layouts.app')
@section('titre', 'Campagnes publicitaires')
@section('contenu')
    <div class="entete-page">
        <div><h1>Campagnes publicitaires</h1>
            <div class="text-doux">Un lien suivi vers votre vitrine pour chaque publicité : vous voyez combien de visites et de commandes elle apporte, et ce qu'elle rapporte.</div></div>
    </div>
    @unless ($vitrineOuverte)
        <div class="alert alert-warning d-flex flex-wrap align-items-center gap-2" role="status">
            <i class="bi bi-shop-window fs-5"></i>
            <div class="flex-grow-1">Votre vitrine en ligne n'est pas publiée : les liens des campagnes n'ouvriront rien tant qu'elle est fermée.</div>
            <a href="{{ route('parametres.edit') }}#vitrine" class="btn btn-sm btn-warning">Publier ma vitrine</a>
        </div>
    @endunless

    <div class="row g-3">
        <div class="col-lg-5 col-xxl-4">
            <form method="post" action="{{ route('campagnes.store') }}" class="bloc bloc-corps" data-sans-confirmation id="nouvelleCampagne">
                @csrf
                <h2 class="h6">Nouvelle campagne</h2>
                @include('campagnes.form', ['c' => null, 'px' => 'n_'])
                <button class="btn btn-primary w-100 mt-3"><i class="bi bi-megaphone me-1"></i>Créer la campagne et son lien</button>
            </form>
        </div>
        <div class="col-lg-7 col-xxl-8">
            @forelse ($campagnes as $c)
                @php
                    $r = $resultats[$c->id];
                    $etat = $c->etat();
                    $lien = $c->lien();
                    $partage = 'https://wa.me/?text='.rawurlencode(($c->message ? $c->message."\n" : '')."Commandez en ligne chez ".boutique()->nom." : ".$lien);
                @endphp
                <article class="bloc mb-3 campagne {{ session('campagneCreee') === $c->id ? 'border-primary' : '' }}" id="campagne-{{ $c->id }}">
                    <div class="bloc-entete">
                        <div class="min-w-0">
                            <h2 class="mb-0 text-truncate"><i class="bi bi-{{ \App\Models\Campagne::CANAUX[$c->canal][1] ?? 'megaphone' }} me-1"></i>{{ $c->nom }}</h2>
                            <div class="small text-doux">{{ $c->libelleCanal() }} · du {{ $c->debut->format('d/m/Y') }}{{ $c->fin ? ' au '.$c->fin->format('d/m/Y') : ', sans date de fin' }}</div>
                        </div>
                        <span class="etat text-nowrap {{ ['en_cours' => 'etat-ok', 'programmee' => 'etat-alerte', 'terminee' => 'etat-neutre', 'arretee' => 'etat-neutre'][$etat] }}">
                            {{ ['en_cours' => 'En cours', 'programmee' => 'Programmée', 'terminee' => 'Terminée', 'arretee' => 'Arrêtée'][$etat] }}</span>
                    </div>
                    <div class="bloc-corps">
                        <label class="form-label small mb-1" for="lien{{ $c->id }}">Lien à partager</label>
                        <div class="input-group mb-3">
                            <input id="lien{{ $c->id }}" class="form-control" value="{{ $lien }}" readonly onfocus="this.select()">
                            <button type="button" class="btn btn-outline-secondary" data-copier="lien{{ $c->id }}" aria-label="Copier le lien"
                                onclick="const i = document.getElementById(this.dataset.copier); i.select(); (navigator.clipboard ? navigator.clipboard.writeText(i.value) : Promise.reject()).catch(() => document.execCommand('copy')); this.innerHTML = '<i class=&quot;bi bi-check2&quot;></i> Copié';"><i class="bi bi-clipboard"></i> Copier</button>
                            <a href="{{ $partage }}" target="_blank" rel="noopener" class="btn btn-success" aria-label="Partager sur WhatsApp"><i class="bi bi-whatsapp"></i></a>
                        </div>
                        <div class="row row-cols-3 row-cols-xxl-5 g-2 text-center resultats-campagne">
                            <div class="col"><div class="small text-doux">Visites</div><div class="fw-bold fs-5">{{ $r['visites'] }}</div></div>
                            <div class="col"><div class="small text-doux">Commandes</div><div class="fw-bold fs-5">{{ $r['commandes'] }}</div>
                                @if ($r['taux'] !== null)<div class="small text-doux">{{ str_replace('.', ',', $r['taux']) }} % des visites</div>@endif</div>
                            <div class="col"><div class="small text-doux">Ventes conclues</div><div class="fw-bold fs-5">{{ $r['ventes'] }}</div></div>
                            <div class="col-6 col-xxl"><div class="small text-doux">Chiffre d'affaires</div><div class="fw-bold montant">{{ gnf($r['ca']) }}</div>
                                @if ($r['commande'] > $r['ca'])<div class="small text-doux">{{ gnf($r['commande']) }} commandés</div>@endif</div>
                            <div class="col-6 col-xxl"><div class="small text-doux">Budget</div><div class="fw-bold montant">{{ $c->budget ? gnf($c->budget) : '—' }}</div>
                                @if ($r['retour'] !== null && $r['ventes'])
                                    <div class="small {{ $r['retour'] >= 1 ? 'text-success' : 'text-danger' }}">{{ str_replace('.', ',', $r['retour']) }} GNF vendus pour 1 GNF</div>
                                @elseif ($c->budget)
                                    <div class="small text-doux">rentabilité à la première vente conclue</div>
                                @endif
                                @if ($r['cout_commande'])<div class="small text-doux">{{ gnf($r['cout_commande']) }} par commande</div>@endif</div>
                        </div>
                        @if ($c->produits->isNotEmpty())
                            <div class="small mt-3"><span class="text-doux">À la une :</span> {{ $c->produits->pluck('designation')->implode(', ') }}</div>
                        @endif
                        @if ($c->message)<div class="small mt-1"><span class="text-doux">Bandeau :</span> {{ $c->message }}</div>@endif
                        <div class="d-flex flex-wrap gap-2 mt-3">
                            <a href="{{ route('devis.index', ['campagne' => $c->id]) }}" class="btn btn-sm btn-light border">Voir les commandes</a>
                            <form method="post" action="{{ route('campagnes.basculer', $c) }}" data-sans-confirmation>@csrf
                                <button class="btn btn-sm btn-light border">{{ $c->actif ? 'Arrêter' : 'Relancer' }}</button></form>
                            @if (! $r['commandes'])
                                <form method="post" action="{{ route('campagnes.destroy', $c) }}" data-confirmer="Supprimer la campagne « {{ $c->nom }} » ? Son lien n'apportera plus rien.">@csrf @method('DELETE')
                                    <button class="btn btn-sm btn-outline-danger">Supprimer</button></form>
                            @endif
                        </div>
                        <details class="mt-3" @if ($errors->any() && old('_campagne') == $c->id) open @endif>
                            <summary class="small">Modifier la campagne</summary>
                            <form method="post" action="{{ route('campagnes.update', $c) }}" class="mt-2" data-sans-confirmation>@csrf @method('PUT')
                                <input type="hidden" name="_campagne" value="{{ $c->id }}">
                                @include('campagnes.form', ['c' => $c, 'px' => 'c'.$c->id.'_'])
                                <button class="btn btn-primary btn-sm mt-2">Enregistrer</button>
                            </form>
                        </details>
                    </div>
                </article>
            @empty
                <div class="bloc bloc-corps">
                    <div class="vide mb-2">Aucune campagne pour l'instant.</div>
                    <p class="small text-doux mb-0">Exemple : vous publiez vos nouveaux pagnes sur votre statut WhatsApp, ou vous payez une publicité Facebook.
                        Créez une campagne, mettez son lien dans la publication : les personnes qui cliquent arrivent sur votre vitrine, vos pagnes en tête.
                        Vous voyez ensuite combien sont venues, combien ont commandé et ce que la pub a rapporté.</p>
                </div>
            @endforelse
        </div>
    </div>
@endsection
