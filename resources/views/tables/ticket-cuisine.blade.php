<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="darkreader-lock">
<title>Ticket cuisine {{ $table->nom }}</title>
<style>
    @page { size: 80mm auto; margin: 3mm; }
    body { font-family: "DejaVu Sans Mono", "Courier New", monospace; font-size: 14px; width: 72mm; margin: 0 auto; color: #000; }
    .c { text-align: center; } .b { font-weight: bold; }
    .sep { border-top: 1px dashed #000; margin: 6px 0; }
    .actions { margin: 12px 0; text-align: center; font-family: sans-serif; }
    @media print { .actions { display: none; } }
    .ligne { margin: 6px 0; }
</style>
</head>
<body>
    <div class="actions"><button onclick="window.print()">Imprimer</button> <button onclick="window.close()">Fermer</button></div>
    <div class="c b" style="font-size:20px">{{ $table->nom }}</div>
    <div class="c">{{ now()->format('d/m/Y H:i') }}</div>
    <div class="sep"></div>
    @forelse ($lignes as $l)
        <div class="ligne"><span class="b">{{ qte($l->quantite) }}×</span> {{ $l->designation }}</div>
    @empty
        <div class="c">Rien de nouveau à préparer.</div>
    @endforelse
    <div class="sep"></div>
    <script>if (!location.search.includes('apercu')) window.addEventListener('load', () => window.print());</script>
</body>
</html>
