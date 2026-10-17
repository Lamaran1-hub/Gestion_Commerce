{{-- Tâches du jour du tableau de bord : une ligne courte par sujet, rendue dans la liste « À faire » --}}
    @if (fonction('relances') && auth()->user()->aPermission('clients.voir'))
        @php
            $anniversaires = \App\Models\Client::whereIn('id', \App\Http\Controllers\ClientController::idsAnniversaires(1))->get()->reject->voeuEnvoyeCetteAnnee();
        @endphp
        @if ($anniversaires->isNotEmpty())
            <div class="alert alert-warning d-flex flex-wrap align-items-center gap-2" role="status">
                <span class="fs-5">🎂</span>
                <div class="flex-grow-1">Anniversaire aujourd'hui : <strong>{{ $anniversaires->take(3)->map->nomComplet()->implode(', ') }}</strong>{{ $anniversaires->count() > 3 ? ' et '.($anniversaires->count() - 3).' autre(s)' : '' }}.
                    Un petit message fait toujours plaisir.</div>
                <a href="{{ route('clients.index', ['segment' => 'anniversaires']) }}" class="btn btn-sm btn-warning">Envoyer les vœux</a>
            </div>
        @endif
    @endif
    @can('ventes.voir')
        @php
            $commandesEnLigne = \App\Models\Devis::commandesATraiter()->latest('id')->get(['id', 'numero', 'client_nom', 'client_telephone', 'total_ttc', 'created_at']);
        @endphp
        @if ($commandesEnLigne->isNotEmpty())
            <div class="alert alert-success d-flex flex-wrap align-items-center gap-2" role="status">
                <i class="bi bi-bag-check fs-5"></i>
                <div class="flex-grow-1"><strong>{{ $commandesEnLigne->count() }} commande(s) en ligne à confirmer</strong>
                    ({{ gnf($commandesEnLigne->sum('total_ttc')) }}) — la plus ancienne date {{ $commandesEnLigne->last()->created_at->diffForHumans() }}.
                    Rappelez vite vos clients : une commande confirmée rapidement est une vente gagnée.</div>
                <a href="{{ route('devis.index', ['etat' => 'en_ligne']) }}" class="btn btn-sm btn-success">Traiter les commandes</a>
            </div>
        @endif
        @php
            // Livraisons prévues aujourd'hui ou en retard
            $livraisonsDues = \App\Models\Vente::aLivrer()->whereNotNull('livraison_prevue_le')->whereDate('livraison_prevue_le', '<=', now()->toDateString())->get(['id', 'livraison_prevue_le']);
            $livraisonsRetard = $livraisonsDues->filter(fn ($v) => $v->livraison_prevue_le->lt(today()))->count();
        @endphp
        @if ($livraisonsDues->isNotEmpty())
            <div class="alert {{ $livraisonsRetard ? 'alert-danger' : 'alert-info' }} d-flex flex-wrap align-items-center gap-2" role="status">
                <i class="bi bi-truck fs-5"></i>
                <div class="flex-grow-1"><strong>{{ $livraisonsDues->count() }} livraison(s) à faire aujourd'hui</strong>{{ $livraisonsRetard ? ', dont '.$livraisonsRetard.' en retard' : '' }}.</div>
                <a href="{{ route('livraisons.index') }}" class="btn btn-sm {{ $livraisonsRetard ? 'btn-danger' : 'btn-primary' }}">Voir les livraisons</a>
            </div>
        @endif
        @php
            // Acomptes encaissés sur des devis expirés : l'argent du client est bloqué, il faut recréer le devis ou rembourser
            $acomptesBloques = \App\Models\Devis::where('statut', 'en_cours')->where('acompte', '>', 0)->whereDate('valable_jusqu_au', '<', now()->toDateString())->get(['id', 'acompte']);
        @endphp
        @if ($acomptesBloques->isNotEmpty())
            <div class="alert alert-warning d-flex flex-wrap align-items-center gap-2" role="status">
                <i class="bi bi-wallet2 fs-5"></i>
                <div class="flex-grow-1"><strong>{{ gnf($acomptesBloques->sum('acompte')) }} d'acomptes clients</strong> sur {{ $acomptesBloques->count() }} devis expiré(s) :
                    recréez le devis au prix du jour (l'acompte suit) ou remboursez le client.</div>
                <a href="{{ route('devis.index', ['etat' => 'expire']) }}" class="btn btn-sm btn-warning">Voir les devis</a>
            </div>
        @endif
    @endcan
    @can('approvisionnements.gerer')
        @php($commandesRetard = \App\Models\CommandeFournisseur::enAttente()->whereNotNull('livraison_prevue_le')->whereDate('livraison_prevue_le', '<', now()->toDateString())->count())
        @if ($commandesRetard)
            <div class="alert alert-info d-flex flex-wrap align-items-center gap-2" role="status">
                <i class="bi bi-clipboard-x fs-5"></i>
                <div class="flex-grow-1"><strong>{{ $commandesRetard }} commande(s) fournisseur</strong> pas encore livrée(s) à la date prévue : relancez le fournisseur.</div>
                <a href="{{ route('commandes-fournisseur.index') }}" class="btn btn-sm btn-primary">Voir les commandes</a>
            </div>
        @endif
    @endcan
    @can('depenses.gerer')
        @if ($chargesAPayer->isNotEmpty())
            <div class="alert {{ $chargesAPayer->contains('etat', 'retard') ? 'alert-warning' : 'alert-info' }} d-flex flex-wrap align-items-center gap-2" role="status">
                <i class="bi bi-calendar2-check fs-5"></i>
                <div class="flex-grow-1"><strong>{{ $chargesAPayer->count() }} charge(s) fixe(s) à payer</strong> ({{ gnf($chargesAPayer->sum(fn ($c) => $c['charge']->montant)) }}) :
                    {{ $chargesAPayer->map(fn ($c) => $c['charge']->motif.($c['etat'] === 'retard' ? ' (en retard)' : ' le '.$c['echeance']->format('d/m')))->implode(', ') }}.</div>
                <a href="{{ route('depenses.index') }}#charges" class="btn btn-sm {{ $chargesAPayer->contains('etat', 'retard') ? 'btn-warning' : 'btn-primary' }}">Payer</a>
            </div>
        @endif
    @endcan
    @if ($caissesASurveiller->isNotEmpty())
        <div class="alert alert-warning d-flex flex-wrap align-items-center gap-2" role="status" id="caissesASurveiller">
            <i class="bi bi-shield-exclamation fs-5"></i>
            <div class="flex-grow-1"><strong>Manques de caisse répétés (30 jours)</strong> :
                {{ $caissesASurveiller->map(fn ($l) => ($l['caissier']?->nomComplet() ?? 'Utilisateur supprimé').' — '.$l['manques'].' manque(s), '.gnf($l['total_manques']))->implode(' ; ') }}.</div>
            <a href="{{ route('clotures.index', ['du' => now()->subDays(30)->toDateString()]) }}#parCaissier" class="btn btn-sm btn-warning">Voir le détail</a>
        </div>
    @endif
    @if ($aPointer && ($aPointer['nb'] || $aPointer['nb_litiges']))
        <div class="alert {{ $aPointer['nb_litiges'] ? 'alert-danger' : 'alert-warning' }} d-flex flex-wrap align-items-center gap-2" role="status" id="rappelPointage">
            <i class="bi bi-phone-vibrate fs-5"></i>
            <div class="flex-grow-1">
                @if ($aPointer['nb'])<strong>Mobile money à vérifier :</strong> {{ $aPointer['nb'] }} paiement(s) ({{ gnf($aPointer['montant']) }}) non pointé(s) depuis plus de {{ \App\Services\PointagePaiements::JOURS_RAPPEL }} jours.@endif
                @if ($aPointer['nb_litiges'])<strong>{{ $aPointer['nb_litiges'] }} paiement(s) introuvable(s)</strong> ({{ gnf($aPointer['litiges']) }}) en litige.@endif
            </div>
            <a href="{{ route('pointage.index', $aPointer['nb_litiges'] && ! $aPointer['nb'] ? ['etat' => 'litiges', 'du' => now()->subYear()->toDateString()] : ['du' => \Carbon\Carbon::parse($aPointer['depuis'] ?? now())->toDateString()]) }}" class="btn btn-sm btn-light border">Pointer</a>
        </div>
    @endif
    @if ($aCompter)
        <div class="alert alert-light border d-flex flex-wrap align-items-center gap-2" role="status">
            <i class="bi bi-arrow-repeat fs-5"></i>
            <div class="flex-grow-1"><strong>Comptage du jour :</strong> {{ $aCompter }} produit(s) à compter, quelques minutes suffisent pour garder un stock juste.</div>
            <a href="{{ route('stock.inventaire', ['tournant' => 1]) }}" class="btn btn-sm btn-outline-primary">Compter</a>
        </div>
    @endif
