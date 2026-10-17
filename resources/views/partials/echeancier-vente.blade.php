{{-- Échéancier du crédit : tranches datées, ce qui en est payé --}}
@if ($tranches->isNotEmpty())
    <div class="mt-3" id="echeancier">
        <div class="d-flex justify-content-between align-items-center mb-1"><strong class="small">Échéancier ({{ $tranches->count() }} tranches)</strong>
            @if ($vente->resteAPayer() > 0)
                @can('paiements.creer')
                    <form method="post" action="{{ route('ventes.echeancier.supprimer', $vente) }}"
                          data-confirmer="Supprimer l'échéancier ? La vente gardera une seule date de paiement." data-confirmer-titre="Échéancier" data-confirmer-bouton="Oui, supprimer">
                        @csrf @method('delete')
                        <button class="btn btn-link btn-sm p-0 text-danger">Supprimer</button>
                    </form>
                @endcan
            @endif
        </div>
        @foreach ($tranches as $t)
            <div class="d-flex justify-content-between align-items-center gap-2 py-1 border-bottom small tranche" data-etat="{{ $t['etat'] }}">
                <span class="text-nowrap">{{ $t['rang'] }}. {{ $t['date']->format('d/m/Y') }}</span>
                <span class="text-end">
                    <strong class="montant text-nowrap">{{ gnf($t['montant']) }}</strong>
                    @switch($t['etat'])
                        @case('payee')<span class="etat etat-payee ms-1">payée</span>@break
                        @case('en_retard')<span class="etat etat-rupture ms-1">en retard{{ $t['paye'] ? ' · reste '.gnf($t['reste']) : '' }}</span>@break
                        @case('entamee')<span class="etat etat-partielle ms-1">reste {{ gnf($t['reste']) }}</span>@break
                    @endswitch
                </span>
            </div>
        @endforeach
    </div>
@endif
