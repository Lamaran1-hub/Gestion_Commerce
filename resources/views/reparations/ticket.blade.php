<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="darkreader-lock">
<title>Réparation {{ $r->numero }} · {{ $boutique->nom }}</title>
<link rel="icon" href="{{ $boutique->logoUrl() ?? logo_plateforme() }}">
<style>
    @page { size: 80mm auto; margin: 3mm; }
    body { font-family: "DejaVu Sans Mono", "Courier New", monospace; font-size: 12px; width: 72mm; margin: 0 auto; color: #000; }
    .c { text-align: center; } .r { text-align: right; } .b { font-weight: bold; }
    .sep { border-top: 1px dashed #000; margin: 6px 0; }
    table { width: 100%; border-collapse: collapse; } td { vertical-align: top; padding: 1px 0; }
    img { max-width: 40mm; max-height: 22mm; }
    .actions { margin: 12px 0; text-align: center; font-family: sans-serif; }
    @media print { .actions { display: none; } }
</style>
</head>
<body>
    <div class="actions"><button onclick="window.print()">Imprimer</button> <button onclick="window.close()">Fermer</button></div>
    <div class="c">
        @if ($boutique->logoUrl())<img src="{{ $boutique->logoUrl() }}" alt=""><br>@endif
        <div class="b" style="font-size:14px">{{ $boutique->nom }}</div>
        @if ($boutique->telephone)<div>Tél : {{ $boutique->telephone }}</div>@endif
    </div>
    <div class="sep"></div>
    <div class="c b" style="font-size:14px">TICKET DE RÉPARATION</div>
    <div>N° : <span class="b">{{ $r->numero }}</span></div>
    <div>Reçu le : {{ $r->created_at->format('d/m/Y H:i') }}</div>
    <div>Client : {{ $r->nomClient() }}</div>
    @if ($r->telephone())<div>Téléphone : {{ $r->telephone() }}</div>@endif
    <div class="sep"></div>
    <div>Appareil : <span class="b">{{ $r->appareil }}</span></div>
    @if ($r->numero_serie)<div>IMEI / N° série : {{ $r->numero_serie }}</div>@endif
    <div>Panne signalée :</div>
    <div>{{ $r->panne }}</div>
    <div class="sep"></div>
    @if ($r->devis)
        <table>
            @foreach ($r->devis->lignes as $l)
                <tr><td colspan="2">{{ $l->designation }}</td></tr>
                <tr><td>{{ qte($l->quantite) }} x {{ gnf($l->prix_unitaire, false) }}</td><td class="r">{{ gnf($l->total, false) }}</td></tr>
            @endforeach
            <tr class="b" style="font-size:14px"><td>TOTAL DEVIS</td><td class="r">{{ gnf($r->devis->total_ttc) }}</td></tr>
            @if ($r->devis->acompte)<tr><td>Acompte versé</td><td class="r">-{{ gnf($r->devis->acompte, false) }}</td></tr>
                <tr class="b"><td>Reste à payer</td><td class="r">{{ gnf($r->devis->resteAPayer()) }}</td></tr>@endif
        </table>
    @else
        <div class="c">Devis établi après diagnostic.</div>
    @endif
    @if ($r->garantie_jours)<div class="sep"></div><div class="c">Garantie {{ $r->garantie_jours }} jour(s) après livraison</div>@endif
    <div class="sep"></div>
    <div class="c">Conservez ce ticket : il est demandé au retrait de l'appareil.</div>
    <script>if (!location.search.includes('apercu')) window.addEventListener('load', () => window.print());</script>
</body>
</html>
