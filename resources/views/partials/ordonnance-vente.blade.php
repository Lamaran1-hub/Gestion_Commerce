{{-- Vente sur ordonnance (Bloc 5 de docs/PROMPT_FINALISATION.md, métier Pharmacie) --}}
@if (metier('pharmacie'))
    @php($o = $vente->ordonnance)
    <div class="bloc mt-3" id="ordonnance">
        <div class="bloc-entete"><h2 class="mb-0"><i class="bi bi-capsule me-1"></i>Ordonnance</h2>
            @if (! $o && $vente->statut === 'validee')<span class="etat etat-alerte">À renseigner</span>@endif</div>
        @if ($o)
            <div class="bloc-corps">
                <div><strong>Prescripteur :</strong> {{ $o->prescripteur }}</div>
                @if ($o->patient_nom)<div><strong>Patient :</strong> {{ $o->patient_nom }}</div>@endif
                @if ($o->numero)<div><strong>N° d'ordonnance :</strong> {{ $o->numero }}</div>@endif
                @if ($o->photo)<a href="{{ route('ordonnances.photo', $o) }}" target="_blank" class="btn btn-sm btn-outline-primary mt-2"><i class="bi bi-image me-1"></i>Voir l'ordonnance scannée</a>@endif
            </div>
        @elseif ($vente->statut === 'validee')
            @can('ventes.creer')
                <form method="post" action="{{ route('ordonnances.enregistrer', $vente) }}" enctype="multipart/form-data" class="bloc-corps row g-2" data-sans-confirmation>
                    @csrf
                    <div class="col-md-4"><label class="form-label small mb-1" for="prescripteur">Prescripteur</label>
                        <input name="prescripteur" id="prescripteur" class="form-control form-control-sm" required placeholder="Dr. ..."></div>
                    <div class="col-md-4"><label class="form-label small mb-1" for="patient_nom">Patient (si différent du client)</label>
                        <input name="patient_nom" id="patient_nom" class="form-control form-control-sm"></div>
                    <div class="col-md-4"><label class="form-label small mb-1" for="numero">N° d'ordonnance</label>
                        <input name="numero" id="numero" class="form-control form-control-sm"></div>
                    <div class="col-md-6"><label class="form-label small mb-1" for="photo">Photo de l'ordonnance (facultatif)</label>
                        <input type="file" name="photo" id="photo" accept="image/*,.pdf" class="form-control form-control-sm"></div>
                    <div class="col-12"><button class="btn btn-sm btn-primary"><i class="bi bi-capsule me-1"></i>Enregistrer l'ordonnance</button></div>
                </form>
            @endcan
        @endif
    </div>
@endif
