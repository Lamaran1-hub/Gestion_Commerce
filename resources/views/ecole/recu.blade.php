<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="darkreader-lock">
<title>Reçu {{ $eleve->nomComplet() }} · {{ $boutique->nom }}</title>
<link rel="icon" href="{{ $boutique->logoUrl() ?? logo_plateforme() }}">
<style>
    @page { size: 80mm auto; margin: 3mm; }
    body { font-family: "DejaVu Sans Mono", "Courier New", monospace; font-size: 12px; width: 72mm; margin: 0 auto; color: #000; }
    .c { text-align: center; } .r { text-align: right; } .b { font-weight: bold; }
    .sep { border-top: 1px dashed #000; margin: 6px 0; }
    table { width: 100%; border-collapse: collapse; } td { vertical-align: top; padding: 1px 0; }
    .actions { margin: 12px 0; text-align: center; font-family: sans-serif; }
    @media print { .actions { display: none; } }
</style>
</head>
<body>
    <div class="actions"><button onclick="window.print()">Imprimer</button> <button onclick="window.close()">Fermer</button></div>
    <div class="c"><div class="b" style="font-size:14px">{{ $boutique->nom }}</div>
        @if ($boutique->telephone)<div>Tél : {{ $boutique->telephone }}</div>@endif</div>
    <div class="sep"></div>
    <div class="c b" style="font-size:14px">REÇU DE SCOLARITÉ</div>
    <div>Élève : <span class="b">{{ $eleve->nomComplet() }}</span></div>
    <div>Classe : {{ $eleve->classe->nom }}</div>
    <div>Responsable : {{ $eleve->responsable->nomComplet() }}</div>
    <div class="sep"></div>
    <table>
        <tr class="b"><td>TOTAL ANNUEL</td><td class="r">{{ gnf($eleve->vente->total_ttc) }}</td></tr>
    </table>
    <div class="sep"></div>
    <div class="b">Échéancier :</div>
    <table>
        @foreach ($tranches as $t)
            <tr><td>Tranche {{ $t['rang'] }} · {{ $t['date']->format('d/m/Y') }}</td><td class="r">{{ $t['etat'] === 'payee' ? 'payée' : gnf($t['montant'], false) }}</td></tr>
        @endforeach
    </table>
    <div class="sep"></div>
    <table><tr class="b"><td>RESTE À PAYER</td><td class="r">{{ gnf($eleve->vente->resteAPayer()) }}</td></tr></table>
    <div class="sep"></div>
    <div class="c">Conservez ce reçu.</div>
    <script>if (!location.search.includes('apercu')) window.addEventListener('load', () => window.print());</script>
</body>
</html>
