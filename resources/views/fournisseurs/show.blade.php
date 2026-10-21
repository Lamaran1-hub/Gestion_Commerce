@extends('layouts.app')
@section('titre', $fournisseur->nom)
@section('contenu')
    <div class="entete-page">
        <div><h1>{{ $fournisseur->nom }}</h1>
            <div class="text-doux">{{ collect([$fournisseur->contact, numero_affiche($fournisseur->telephone) ?: null, $fournisseur->adresse])->filter()->implode(' · ') ?: 'Aucune coordonnée enregistrée' }}</div></div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('fournisseurs.edit', $fournisseur) }}" class="btn btn-outline-primary"><i class="bi bi-pencil me-1"></i>Modifier</a>
            @can('approvisionnements.gerer')
                <a href="{{ route('approvisionnements.create', ['fournisseur_id' => $fournisseur->id]) }}" class="btn btn-primary"><i class="bi bi-truck me-1"></i>Nouvelle réception</a>
            @endcan
        </div>
    </div>
    <div class="row g-3 mb-3">
        <div class="col-6 col-md-4"><div class="bloc kpi h-100"><div class="etiquette">Total acheté</div><div class="valeur montant">{{ gnf($totalAppro) }}</div>
            <div class="small text-doux">{{ $receptions->total() }} réception(s)</div></div></div>
        <div class="col-6 col-md-4"><div class="bloc kpi h-100"><div class="etiquette">Reste à lui payer</div><div class="valeur montant {{ $du ? 'text-danger' : '' }}">{{ gnf($du) }}</div>
            @if ($du > 0)
                @can('approvisionnements.gerer')<a href="{{ route('fournisseurs.dettes') }}" class="small">Régler</a>@endcan
            @else
                <div class="small text-doux">Tout est réglé</div>
            @endif</div></div>
        @if ($avoir > 0)
            <div class="col-12 col-md-4"><div class="bloc kpi h-100"><div class="etiquette">Avoir chez lui</div><div class="valeur montant text-success">{{ gnf($avoir) }}</div>
                <div class="small text-doux">à déduire d'un prochain règlement</div></div></div>
        @endif
    </div>
    <div class="row g-3">
        <div class="col-lg-7">
            <div class="bloc">
                <div class="bloc-entete"><h2 class="mb-0">Réceptions</h2>
                    @can('approvisionnements.gerer')<a href="{{ route('approvisionnements.index', ['fournisseur_id' => $fournisseur->id]) }}" class="small">Filtrer par période</a>@endcan</div>
                <div class="table-responsive"><table class="table table-hover mb-0 align-middle" data-cartes="non">
                    <thead><tr><th>N°</th><th class="d-none d-sm-table-cell">Date</th><th class="text-end">Montant</th><th class="d-none d-sm-table-cell">Règlement</th></tr></thead>
                    <tbody>
                    @forelse ($receptions as $a)
                        @php
                            $etat = $a->resteAPayer() === 0
                                ? '<span class="etat etat-ok">Réglée</span>'
                                : '<span class="etat '.($a->enRetard() ? 'etat-rupture' : 'etat-alerte').'">Reste '.e(gnf($a->resteAPayer())).'</span>';
                        @endphp
                        <tr><td class="text-nowrap">
                                @can('approvisionnements.gerer')<a href="{{ route('approvisionnements.show', $a) }}" class="fw-semibold">{{ $a->numero }}</a>@else<span class="fw-semibold">{{ $a->numero }}</span>@endcan
                                <div class="small text-doux d-sm-none">{{ $a->date_appro->format('d/m/Y') }}</div></td>
                            <td class="text-nowrap d-none d-sm-table-cell">{{ $a->date_appro->format('d/m/Y') }}</td>
                            <td class="text-end montant text-nowrap">{{ gnf($a->total) }}<div class="d-sm-none mt-1">{!! $etat !!}</div></td>
                            <td class="d-none d-sm-table-cell">{!! $etat !!}</td></tr>
                    @empty
                        <tr><td colspan="4" class="vide"><i class="bi bi-truck"></i>Aucune réception de ce fournisseur pour l'instant.</td></tr>
                    @endforelse
                    </tbody>
                </table></div>
            </div>
            <div class="mt-3">{{ $receptions->links() }}</div>
        </div>
        <div class="col-lg-5">
            <div class="bloc">
                <div class="bloc-entete"><h2 class="mb-0">Produits fournis</h2><span class="small text-doux">{{ $produits->count() }}</span></div>
                <div class="bloc-corps">
                    @forelse ($produits as $p)
                        <div class="d-flex justify-content-between align-items-center gap-2 py-2 border-bottom">
                            <div class="min-w-0"><a href="{{ route('produits.show', $p) }}" class="fw-semibold">{{ $p->designation }}</a>
                                @can('produits.prix_achat')<div class="small text-doux">acheté {{ gnf($p->prix_achat) }}</div>@endcan</div>
                            <span class="etat etat-{{ $p->etatStock() }} text-nowrap">{{ qte($p->stock) }} {{ $p->unite }}</span>
                        </div>
                    @empty
                        <p class="small text-doux mb-0">Aucun produit rattaché. Choisissez ce fournisseur dans la fiche d'un produit pour le retrouver ici et dans « À commander ».</p>
                    @endforelse
                </div>
            </div>
            @if ($fournisseur->email)<div class="bloc bloc-corps mt-3 small"><i class="bi bi-envelope me-1"></i><a href="mailto:{{ $fournisseur->email }}">{{ $fournisseur->email }}</a></div>@endif
        </div>
    </div>
@endsection
