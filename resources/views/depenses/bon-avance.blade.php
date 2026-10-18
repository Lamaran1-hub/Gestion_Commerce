<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="darkreader-lock">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Bon d'avance n° {{ $a->id }} · {{ $boutique->nom }}</title>
<link rel="icon" href="{{ $boutique->logoUrl() ?? logo_plateforme() }}">
<style>
    /* Ticket pour imprimante thermique 80 mm (même format que le reçu de caisse) */
    @page { size: 80mm auto; margin: 3mm; }
    body { font-family: "DejaVu Sans Mono", "Courier New", monospace; font-size: 12px; width: 72mm; max-width: 100%; margin: 0 auto; color: #000; }
    .c { text-align: center; } .r { text-align: right; white-space: nowrap; padding-left: 6px; } .b { font-weight: bold; }
    .sep { border-top: 1px dashed #000; margin: 6px 0; }
    .cadre { border: 2px solid #000; padding: 6px; margin: 6px 0; text-align: center; }
    .montant { font-size: 20px; font-weight: bold; }
    .signature { height: 16mm; border-bottom: 1px solid #000; margin-top: 2px; }
    table { width: 100%; border-collapse: collapse; } td { vertical-align: top; padding: 1px 0; }
    img { max-width: 40mm; max-height: 22mm; }
    .actions { margin: 12px 0; text-align: center; font-family: sans-serif; display: flex; gap: 6px; justify-content: center; flex-wrap: wrap; }
    .actions button { font: 14px sans-serif; padding: 6px 10px; border: 1px solid #999; border-radius: 6px; background: #fff; color: #000; cursor: pointer; }
    @media print { .actions { display: none; } }
</style>
</head>
<body>
    <div class="actions">
        <button type="button" onclick="window.print()">Imprimer</button>
        <button type="button" onclick="window.close()">Fermer</button>
    </div>
    <div class="c">
        @if ($boutique->logoUrl())<img src="{{ $boutique->logoUrl() }}" alt=""><br>@endif
        <div class="b" style="font-size:14px">{{ $boutique->nom }}</div>
        @if ($boutique->adresse || $boutique->ville)<div>{{ collect([$boutique->adresse, $boutique->ville])->filter()->implode(', ') }}</div>@endif
        @if ($boutique->telephone)<div>Tél : {{ $boutique->telephone }}</div>@endif
    </div>
    <div class="sep"></div>
    <div class="c b" style="font-size:15px">BON D'AVANCE SUR SALAIRE</div>
    <div class="sep"></div>
    <div>N° : {{ $a->id }}</div>
    <div>Date : {{ $a->created_at->format('d/m/Y H:i') }}</div>
    <div>Employé : <span class="b">{{ $a->employe?->nomComplet() ?? '—' }}</span></div>
    <div>Remise par : {{ $a->auteur?->nomComplet() ?? '—' }}</div>
    <div>Mode : {{ libelle_mode($a->depense?->mode ?? 'especes') }}</div>
    @if ($a->motif)<div>Motif : {{ $a->motif }}</div>@endif

    <div class="cadre"><div>Montant avancé</div><div class="montant">{{ gnf($a->montant) }}</div></div>

    <table>
        @if ($salaire)<tr><td>Salaire mensuel</td><td class="r">{{ gnf($salaire->montant) }}</td></tr>@endif
        @if ($a->retenue)
            <tr class="b"><td>Retenue sur le salaire du {{ $a->retenue->date_depense->format('d/m/Y') }}</td><td class="r">{{ gnf($a->montant) }}</td></tr>
        @else
            <tr><td>Total des avances en cours</td><td class="r">{{ gnf($totalEnCours) }}</td></tr>
            @if ($salaire)<tr class="b"><td>Reste à toucher ce mois</td><td class="r">{{ gnf(max(0, $salaire->montant - $totalEnCours)) }}</td></tr>@endif
        @endif
    </table>

    <div class="sep"></div>
    <div style="font-size:11px">
        Je reconnais avoir reçu la somme ci-dessus à titre d'avance sur mon salaire.
        Elle sera retenue sur mon prochain salaire.
    </div>
    <table style="margin-top:6px">
        <tr style="font-size:11px"><td style="width:50%;padding-right:4px">Signature employé</td><td style="width:50%;padding-left:4px">Pour la boutique</td></tr>
        <tr><td style="padding-right:4px"><div class="signature"></div></td><td style="padding-left:4px"><div class="signature"></div></td></tr>
    </table>
    <script>if (location.search.includes('imprimer')) window.addEventListener('load', () => window.print());</script>
</body>
</html>
