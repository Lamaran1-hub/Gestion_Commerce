{{-- Formulaire d'une campagne (création ou modification) ; $c : campagne modifiée ou null, $px : préfixe des identifiants --}}
@php
    // Valeurs saisies renvoyées après une erreur : seulement dans le formulaire qui les a envoyées
    $saisi = old('_campagne') == $c?->id;
    $v = fn (string $champ, $defaut) => $saisi ? old($champ, $defaut) : $defaut;
    $choisis = $v('produits', $c?->produits->pluck('id')->all() ?? []);
@endphp
<div class="row g-2">
    <div class="col-12"><label class="form-label small" for="{{ $px }}nom">Nom de la campagne</label>
        <input name="nom" id="{{ $px }}nom" class="form-control" maxlength="80" required value="{{ $v('nom', $c?->nom) }}" placeholder="Ex. : Tabaski — pagnes et chaussures"></div>
    <div class="col-sm-6 col-lg-12 col-xl-6"><label class="form-label small" for="{{ $px }}canal">Où la publiez-vous ?</label>
        <select name="canal" id="{{ $px }}canal" class="form-select">
            @foreach (\App\Models\Campagne::CANAUX as $cle => [$libelle])
                <option value="{{ $cle }}" @selected($v('canal', $c?->canal ?? 'whatsapp') === $cle)>{{ $libelle }}</option>
            @endforeach
        </select></div>
    <div class="col-sm-6 col-lg-12 col-xl-6"><label class="form-label small" for="{{ $px }}budget">Budget dépensé (facultatif)</label>
        <div class="input-group"><input name="budget" id="{{ $px }}budget" class="form-control text-end" inputmode="numeric" data-montant
            value="{{ $v('budget', $c?->budget ?: '') }}" placeholder="0"><span class="input-group-text">GNF</span></div>
        <div class="form-text">Sponsorisation, impression des affiches… pour savoir si la pub est rentable.</div></div>
    <div class="col-6"><label class="form-label small" for="{{ $px }}debut">Du</label>
        <input type="date" name="debut" id="{{ $px }}debut" class="form-control" required value="{{ $v('debut', $c?->debut?->toDateString() ?? now()->toDateString()) }}"></div>
    <div class="col-6"><label class="form-label small" for="{{ $px }}fin">Au (facultatif)</label>
        <input type="date" name="fin" id="{{ $px }}fin" class="form-control" value="{{ $v('fin', $c?->fin?->toDateString()) }}"></div>
    <div class="col-12"><label class="form-label small" for="{{ $px }}message">Bandeau affiché aux visiteurs venus par ce lien (facultatif)</label>
        <input name="message" id="{{ $px }}message" class="form-control" maxlength="200" value="{{ $v('message', $c?->message) }}" placeholder="Ex. : -10 % sur les pagnes jusqu'à dimanche, livraison gratuite à Ratoma"></div>
    <div class="col-12">
        <label class="form-label small mb-1">Produits mis en avant <span class="text-doux">(en tête de la vitrine, 12 au plus)</span></label>
        @if ($produits->isEmpty())
            <div class="small text-doux">Aucun produit en vitrine pour l'instant.</div>
        @else
            <input type="search" class="form-control form-control-sm mb-1" placeholder="Filtrer les produits" aria-label="Filtrer les produits"
                oninput="const t = this.value.toLowerCase(); this.nextElementSibling.querySelectorAll('.form-check').forEach(e => e.hidden = !e.textContent.toLowerCase().includes(t));">
            <div class="border rounded p-2 choix-produits">
                @foreach ($produits as $p)
                    <div class="form-check"><input class="form-check-input" type="checkbox" name="produits[]" value="{{ $p->id }}" id="{{ $px }}p{{ $p->id }}" @checked(in_array($p->id, array_map('intval', $choisis), true))>
                        <label class="form-check-label" for="{{ $px }}p{{ $p->id }}">{{ $p->designation }}</label></div>
                @endforeach
            </div>
        @endif
    </div>
</div>
