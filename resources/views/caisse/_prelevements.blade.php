{{-- Prélèvements : le surplus d'espèces du tiroir est remis au responsable en cours de journée --}}
@php($estResponsable = \App\Services\AccordResponsable::estResponsable(auth()->user()))
<div class="bloc mt-3" id="prelevement">
    <div class="bloc-entete"><h2 class="mb-0"><i class="bi bi-safe me-1"></i>Prélèvements</h2>
        @if ($plafond)<span class="small text-doux">Plafond du tiroir : {{ gnf($plafond) }}</span>@endif</div>
    <div class="bloc-corps">
        @if ($plafond && $bilan['especes_theoriques'] > $plafond)
            <div class="alert alert-warning py-2" id="alertePlafond"><i class="bi bi-exclamation-triangle me-1"></i>
                Le tiroir dépasse le plafond de <strong>{{ gnf($bilan['especes_theoriques'] - $plafond) }}</strong> : remettez ce surplus au responsable.</div>
        @endif
        @if ($prelevements->isNotEmpty())
            <table class="table table-sm align-middle" id="listePrelevements">
                <tbody>
                @foreach ($prelevements as $p)
                    <tr><td class="small">{{ $p->created_at->format('H:i') }} · remis à {{ $p->responsable?->nomComplet() ?? '—' }}@if ($p->note)<div class="text-doux">{{ $p->note }}</div>@endif</td>
                        <td class="text-end montant text-nowrap">{{ gnf($p->montant) }}</td>
                        @if ($estResponsable)
                            <td class="text-end" style="width:1%"><form method="post" action="{{ route('clotures.prelevement.annuler', $p) }}" data-confirmer="Annuler ce prélèvement de {{ gnf($p->montant) }} ? L'argent est considéré comme revenu dans le tiroir.">
                                @csrf @method('DELETE')<button class="btn btn-sm btn-link text-danger p-0" aria-label="Annuler le prélèvement de {{ gnf($p->montant) }}"><i class="bi bi-x-circle"></i></button></form></td>
                        @endif
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
        @if (! $estResponsable && $responsables->isEmpty())
            <div class="small text-doux">Aucun responsable n'a encore choisi son code d'accord (Mon profil) : le prélèvement ne peut pas être confirmé.</div>
        @else
            <form method="post" action="{{ route('clotures.prelever') }}" class="row g-2" id="formPrelevement"
                  data-confirmer="Retirer cet argent du tiroir et le remettre au responsable ?" data-confirmer-titre="Prélèvement">
                @csrf
                <div class="col-sm-6"><label class="form-label small mb-1" for="prelevement_montant">Montant retiré (GNF)</label>
                    <input name="montant" id="prelevement_montant" data-montant inputmode="numeric" class="form-control text-end" required
                           value="{{ old('montant', $plafond && $bilan['especes_theoriques'] > $plafond ? $bilan['especes_theoriques'] - $plafond : '') }}"></div>
                <div class="col-sm-6"><label class="form-label small mb-1" for="prelevement_note">Note (facultatif)</label>
                    <input name="note" id="prelevement_note" maxlength="200" class="form-control" placeholder="Ex. : mis au coffre" value="{{ old('note') }}"></div>
                @if (! $estResponsable)
                    <div class="col-12"><div class="p-2 rounded border" id="accordPrelevement">
                        <div class="small fw-semibold mb-1"><i class="bi bi-key me-1"></i>Le responsable qui prend l'argent confirme</div>
                        <div class="d-flex gap-2">
                            <select name="responsable_id" class="form-select form-select-sm" aria-label="Responsable qui prend l'argent">
                                @foreach ($responsables as $r)<option value="{{ $r->id }}">{{ $r->nomComplet() }}</option>@endforeach
                            </select>
                            <input type="password" name="code_accord" class="form-control form-control-sm" style="max-width:140px;min-width:110px" inputmode="numeric" maxlength="6"
                                   placeholder="Code" aria-label="Code du responsable" autocomplete="off" required>
                        </div>
                    </div></div>
                @endif
                <div class="col-12 d-grid"><button class="btn btn-outline-primary"><i class="bi bi-box-arrow-up me-1"></i>Enregistrer le prélèvement</button></div>
                <div class="col-12 form-text mt-0">L'argent remis sort des espèces attendues à la clôture et figure sur le rapport Z.</div>
            </form>
        @endif
    </div>
</div>
