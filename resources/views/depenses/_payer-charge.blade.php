{{-- Paiement en un clic d'une charge fixe du mois (page Dépenses, bloc « Charges fixes ») --}}
@php
    // Salaire d'un employé : ses avances du mois sont déjà sorties de la caisse, on ne verse que le net
    $avanceEnCours = $ch->employe_id ? (int) ($avancesParEmploye[$ch->employe_id] ?? 0) : 0;
    $net = max(0, $ch->montant - $avanceEnCours);
@endphp
<form method="post" action="{{ route('depenses.store') }}" class="d-inline-flex flex-wrap gap-1 justify-content-end align-items-center"
      data-confirmer="{{ $avanceEnCours ? 'Payer le salaire « '.$ch->motif.' » : '.gnf($ch->montant).' − '.gnf($avanceEnCours).' d\'avances = '.gnf($net).' à verser ?' : 'Enregistrer le paiement de « '.$ch->motif.' » ?' }}"
      data-confirmer-titre="Payer une charge fixe" data-confirmer-bouton="Oui, payer">@csrf
    @if ($avanceEnCours)<span class="small text-doux w-100 text-end">− {{ gnf($avanceEnCours) }} d'avance(s) : net à verser</span>@endif
    <input type="hidden" name="charge_fixe_id" value="{{ $ch->id }}">
    <input type="hidden" name="motif" value="{{ $ch->motif }} — {{ now()->translatedFormat('F Y') }}">
    <input type="hidden" name="categorie" value="{{ $ch->categorie }}">
    <input type="hidden" name="date_depense" value="{{ now()->toDateString() }}">
    <input name="montant" data-montant inputmode="numeric" value="{{ number_format($net, 0, ',', ' ') }}" class="form-control form-control-sm text-end" style="width:7.5rem" aria-label="Montant payé">
    <select name="mode" class="form-select form-select-sm" style="width:auto" aria-label="Payée par">
        @foreach (config('gestion.modes_paiement') as $k => $lib)<option value="{{ $k }}" @selected($ch->mode === $k)>{{ $lib }}</option>@endforeach
    </select>
    <button class="btn btn-sm btn-primary">Payer</button></form>
