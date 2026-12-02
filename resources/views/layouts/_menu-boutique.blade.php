{{--
    Menu d'une boutique : chaque rubrique ouvre un méga-menu plein écran (grille de cartes, comme un
    sommaire) plutôt que de se déplier sur place — la modale est poussée hors de <aside class="barre">
    via @push('modales') car celle-ci passe en transform: translateX(...) sur mobile/tablette, ce qui
    casserait le position: fixed d'une modale Bootstrap imbriquée dedans.
    Chaque lien : [route, icône, libellé, motif de route actif, pastille, visible]
--}}
@php
    $peut = fn (string $permission) => $user->aPermission($permission);
    $gestion = $peut('utilisateurs.gerer') || $peut('parametres.gerer');
    $stock = $peut('produits.voir');
    $achats = $stock && $peut('approvisionnements.gerer');
    $nbPromos = fonction('promotions') && $stock && $peut('produits.gerer') ? \App\Models\Promotion::enCours()->count() : 0;
    $nbPerimes = fonction('peremptions') && $stock ? app(\App\Services\Peremption::class)->lots(0)->count() : 0;
    $nbDettesRetard = $achats ? \App\Models\Approvisionnement::avecReste()->whereNotNull('echeance')->whereDate('echeance', '<', now()->toDateString())->count() : 0;

    $rubriques = [
        ['Ventes', 'receipt', [
            ['ventes.index', 'receipt', 'Historique des ventes', 'ventes.index', null, $peut('ventes.voir')],
            ['devis.index', 'file-earmark-text', 'Devis / proforma', 'devis.*', $nbCommandesEnLigne, $peut('ventes.voir')],
            ['credits.index', 'hourglass-split', 'Crédits clients', 'credits.*', null, $peut('ventes.voir')],
            ['clotures.index', 'lock', 'Clôtures de caisse', 'clotures.*', null, $peut('ventes.voir')],
            ['livraisons.index', 'truck', 'Livraisons', 'livraisons.*', $nbLivraisons, $peut('ventes.voir')],
            ['garanties.index', 'shield-check', 'Garanties', 'garanties.*', null, $peut('ventes.voir')],
        ]],
        ['Métiers', 'phone-vibrate', [
            ['reparations.index', 'phone-vibrate', 'Réparations', 'reparations.*', null, metier('reparation') && $peut('ventes.voir')],
            ['tables.index', 'grid-3x3-gap', 'Plan de salle', 'tables.*', null, metier('restaurant') && $peut('ventes.voir')],
            ['ecole.index', 'mortarboard', 'Élèves', 'ecole.index|ecole.create|ecole.show', null, metier('ecole') && $peut('ventes.voir')],
            ['ecole.classes', 'collection', 'Classes', 'ecole.classes', null, metier('ecole') && $peut('ventes.voir')],
            ['ecole.impayes', 'exclamation-triangle', 'Impayés par classe', 'ecole.impayes', null, metier('ecole') && $peut('ventes.voir')],
            ['imprimerie.index', 'printer', 'Commandes', 'imprimerie.*', null, metier('imprimerie') && $peut('ventes.voir')],
            ['chantiers.index', 'cone-striped', 'Chantiers', 'chantiers.*', null, metier('btp') && $peut('ventes.voir')],
            ['ventes.index', 'capsule', 'Ventes sur ordonnance', 'ventes.index', null, metier('pharmacie') && $peut('ventes.voir'), ['ordonnance' => 1]],
            ['stock.peremptions', 'calendar-x', 'Péremptions', 'stock.peremptions', $nbPerimes, (metier('pharmacie') || metier('alimentation')) && $stock],
        ]],
        ['Clients', 'people', [
            ['clients.index', 'people', 'Clients', 'clients.*', null, $peut('clients.voir')],
            ['cartes-cadeaux.index', 'gift', 'Cartes cadeaux', 'cartes-cadeaux.*', null, $peut('ventes.voir')],
            ['consignes.index', 'recycle', 'Consignes (emballages)', 'consignes.*', null, $peut('ventes.voir')],
            ['campagnes.index', 'megaphone', 'Campagnes publicitaires', 'campagnes.*', null, fonction('vitrine') && $peut('ventes.voir') && $peut('parametres.gerer')],
        ]],
        ['Stock', 'box-seam', [
            ['produits.index', 'box-seam', 'Produits', 'produits.*', $nbAlertes, $stock],
            ['promotions.index', 'percent', 'Promotions', 'promotions.*', $nbPromos, fonction('promotions') && $stock && $peut('produits.gerer')],
            ['stock.inventaire', 'clipboard-check', 'Inventaire', 'stock.inventaire', null, $stock && $peut('stock.ajuster')],
            ['stock.mouvements', 'arrow-left-right', 'Mouvements de stock', 'stock.mouvements', null, $stock],
            ['stock.peremptions', 'calendar-x', 'Péremptions', 'stock.peremptions', $nbPerimes, fonction('peremptions') && $stock],
        ]],
        ['Achats', 'truck', [
            ['stock.a-commander', 'cart-check', 'À commander', 'stock.a-commander', null, $achats],
            ['commandes-fournisseur.index', 'clipboard-check', 'Commandes fournisseurs', 'commandes-fournisseur.*', null, $achats],
            ['approvisionnements.index', 'truck', 'Approvisionnements', 'approvisionnements.*', null, $achats],
            ['transferts.index', 'arrow-left-right', 'Transferts', 'transferts.*', $nbTransfertsAttente, $achats && $b?->entreprise_id],
            ['fournisseurs.index', 'building', 'Fournisseurs', 'fournisseurs.index|fournisseurs.show|fournisseurs.create|fournisseurs.edit', null, $stock && $peut('fournisseurs.gerer')],
            ['fournisseurs.dettes', 'journal-minus', 'Dettes fournisseurs', 'fournisseurs.dettes', $nbDettesRetard, $achats],
        ]],
        ['Argent', 'wallet2', [
            ['depenses.index', 'wallet2', 'Dépenses', 'depenses.*', null, $peut('depenses.gerer')],
            ['tresorerie.index', 'bank', 'Trésorerie', 'tresorerie.*', null, fonction('tresorerie') && $peut('tresorerie.gerer')],
            ['pointage.index', 'phone-vibrate', 'Pointage mobile money', 'pointage.*', null, $peut('tresorerie.gerer') && ($peut('ventes.voir') || $peut('clients.voir'))],
            ['rapports.index', 'file-earmark-bar-graph', 'Rapports', 'rapports.*', null, $peut('rapports.voir')],
            ['assistant-chiffres.index', 'chat-square-text', 'Assistant chiffres', 'assistant-chiffres.*', null, $peut('rapports.voir')],
        ]],
        ['Équipe', 'person-check', [
            ['equipe.index', 'person-check', 'Équipe et présences', 'equipe.*', null, $gestion && fonction('equipe')],
            ['commissions.index', 'cash-stack', 'Commissions', 'commissions.*', null, $gestion && fonction('equipe') && $peut('utilisateurs.gerer')],
            ['utilisateurs.index', 'person-badge', 'Utilisateurs', 'utilisateurs.*', null, $peut('utilisateurs.gerer')],
            ['roles.index', 'shield-lock', 'Rôles et droits', 'roles.*', null, $peut('utilisateurs.gerer')],
        ]],
        ['Réglages', 'gear', [
            ['parametres.edit', 'gear', 'Paramètres', 'parametres.*', null, $peut('parametres.gerer')],
            ['reseau.index', 'shop-window', $mesBoutiques->count() > 1 ? 'Mes boutiques' : 'Ajouter une boutique', 'reseau.*', null, $gestion && $user->role?->systeme],
            ['abonnement', 'patch-check', 'Ma licence', 'abonnement', null, true],
        ]],
        ['Aide', 'question-circle', [
            ['aide.index', 'question-circle', "Centre d'aide", 'aide.*', null, true],
            ['nouveautes.index', 'megaphone', 'Nouveautés', 'nouveautes.*', $nbAnnonces, true],
            ['assistance.index', 'life-preserver', 'Assistance', 'assistance.*', $nbReponses, true],
        ]],
    ];
    $rubriques = collect($rubriques)->map(fn ($r) => [$r[0], $r[1], collect($r[2])->filter(fn ($l) => $l[5])->values()])->filter(fn ($r) => $r[2]->isNotEmpty());
    $estActif = fn (array $l) => request()->routeIs(...explode('|', $l[3]));
@endphp
@can('ventes.creer')
    <a href="{{ route('ventes.create') }}" class="btn btn-primary caisse d-flex align-items-center justify-content-center gap-2">
        <i class="bi bi-cart-plus"></i> Nouvelle vente
    </a>
@endcan
@can('dashboard.voir') {!! $lien('dashboard', 'grid-1x2', 'Tableau de bord') !!} @endcan
{!! $lien('messagerie.index', 'chat-dots', 'Messagerie', 'messagerie.*', $nbMessages ?: null) !!}
@foreach ($rubriques as [$titre, $icone, $liens])
    @php
        $slug = \Illuminate\Support\Str::slug($titre);
        $ouverte = $liens->contains($estActif);
        $alertes = $liens->sum(fn ($l) => (int) $l[4]);
    @endphp
    @if ($liens->count() === 1)
        {{-- Un seul lien : inutile d'ouvrir un méga-menu pour une seule destination --}}
        <a class="lien {{ $estActif($liens[0]) ? 'actif' : '' }}" href="{{ route($liens[0][0], $liens[0][6] ?? []) }}" @if ($estActif($liens[0])) aria-current="page" @endif>
            <i class="bi bi-{{ $liens[0][1] }}"></i><span>{{ $liens[0][2] }}</span>
            @if ($liens[0][4])<span class="pastille">{{ $liens[0][4] }}</span>@endif</a>
    @else
        <button type="button" class="lien {{ $ouverte ? 'actif' : '' }}" data-bs-toggle="modal" data-bs-target="#rubrique-{{ $slug }}">
            <i class="bi bi-{{ $icone }}"></i><span>{{ $titre }}</span>
            @if ($alertes)<span class="pastille" title="{{ $alertes }} à traiter">{{ $alertes }}</span>@endif
            <i class="bi bi-chevron-right chevron-ouverture" aria-hidden="true"></i>
        </button>
        @push('modales')
            <div class="modal fade mega-menu" id="rubrique-{{ $slug }}" tabindex="-1" aria-labelledby="megaTitre{{ $slug }}" aria-hidden="true">
                <div class="modal-dialog modal-dialog-scrollable modal-fullscreen-sm-down modal-xl">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h2 class="modal-title d-flex align-items-center gap-2" id="megaTitre{{ $slug }}"><i class="bi bi-{{ $icone }}"></i>{{ $titre }}</h2>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
                        </div>
                        <div class="modal-body">
                            <div class="mega-grille">
                                @foreach ($liens as $l)
                                    <a class="mega-carte {{ $estActif($l) ? 'actif' : '' }}" href="{{ route($l[0], $l[6] ?? []) }}" @if ($estActif($l)) aria-current="page" @endif>
                                        <i class="bi bi-{{ $l[1] }}"></i><span>{{ $l[2] }}</span>
                                        @if ($l[4])<span class="pastille">{{ $l[4] }}</span>@endif</a>
                                @endforeach
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        @endpush
    @endif
@endforeach
