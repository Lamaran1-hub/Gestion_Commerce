@extends('layouts.app')
@section('titre', $eleve->nomComplet())
@section('contenu')
    <div class="entete-page">
        <div><h1>{{ $eleve->nomComplet() }}</h1>
            <div class="text-doux">{{ $eleve->classe->nom }} · responsable {{ $eleve->responsable->nomComplet() }}
                @if ($eleve->responsable->telephone) · <a href="tel:{{ $eleve->responsable->telephone }}">{{ $eleve->responsable->telephone }}</a>@endif</div></div>
        @if ($eleve->vente)<a href="{{ route('ecole.recu', $eleve) }}" target="_blank" class="btn btn-outline-primary"><i class="bi bi-printer me-1"></i>Reçu</a>@endif
    </div>
    <div class="row g-4">
        <div class="col-lg-8">
            @if ($eleve->vente)
                <div class="bloc"><table class="table mb-0">
                    <thead><tr><th>Tranche</th><th>Échéance</th><th class="text-end">Montant</th><th>État</th></tr></thead>
                    <tbody>@foreach ($tranches as $t)
                        <tr><td>{{ $t['rang'] }}</td><td>{{ $t['date']->format('d/m/Y') }}</td><td class="text-end montant">{{ gnf($t['montant']) }}</td>
                            <td><span class="etat {{ ['payee' => 'etat-ok', 'en_retard' => 'etat-rupture', 'entamee' => 'etat-alerte', 'a_venir' => 'etat-neutre'][$t['etat']] }}">
                                {{ ['payee' => 'Payée', 'en_retard' => 'En retard', 'entamee' => 'Entamée', 'a_venir' => 'À venir'][$t['etat']] }}</span></td></tr>
                    @endforeach</tbody>
                    <tfoot><tr><td colspan="2" class="text-end fw-bold">Reste à payer</td><td class="text-end fw-bold montant" colspan="2">{{ gnf($eleve->vente->resteAPayer()) }}</td></tr></tfoot>
                </table></div>
                <a href="{{ route('ventes.show', $eleve->vente) }}" class="small">Voir la vente {{ $eleve->vente->numero }} (encaisser un versement, etc.)</a>
            @else
                <div class="vide"><i class="bi bi-mortarboard"></i>Aucun frais enregistré pour cet élève.</div>
            @endif
        </div>
        <div class="col-lg-4">
            @can('ventes.creer')
                @if (! $eleve->vente || $eleve->vente->resteAPayer() === 0)
                    <form method="post" action="{{ route('ecole.renouveler', $eleve) }}" class="bloc bloc-corps row g-2">
                        @csrf
                        <div class="col-12"><h2 class="h6 mb-1">{{ $eleve->vente ? 'Nouvelle année scolaire' : 'Établir les frais' }}</h2></div>
                        <div class="col-12"><label class="form-label small mb-1" for="produit_id">Nature des frais</label>
                            <select name="produit_id" id="produit_id" class="form-select form-select-sm" required>
                                @foreach ($produits as $p)<option value="{{ $p->id }}" data-prix="{{ $p->prix_vente }}">{{ $p->designation }}</option>@endforeach</select></div>
                        <div class="col-12"><label class="form-label small mb-1" for="montant">Montant total</label>
                            <input name="montant" id="montant" data-montant inputmode="numeric" class="form-control form-control-sm" required></div>
                        <div class="col-6"><label class="form-label small mb-1" for="tranches">Mensualités</label>
                            <input type="number" name="tranches" id="tranches" min="2" max="24" value="9" class="form-control form-control-sm" required></div>
                        <div class="col-6"><label class="form-label small mb-1" for="premiere_echeance">Première échéance</label>
                            <input type="date" name="premiere_echeance" id="premiere_echeance" value="{{ now()->toDateString() }}" min="{{ now()->toDateString() }}" class="form-control form-control-sm" required></div>
                        <div class="col-12 d-grid"><button class="btn btn-sm btn-primary">Enregistrer</button></div>
                    </form>
                @endif
            @endcan
        </div>
    </div>
@endsection
@push('scripts')
<script>document.getElementById('produit_id')?.addEventListener('change', (e) => {
    const prix = e.target.selectedOptions[0]?.dataset.prix;
    if (prix) document.getElementById('montant').value = Number(prix).toLocaleString('fr-FR');
});</script>
@endpush
