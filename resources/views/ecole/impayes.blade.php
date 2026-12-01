@extends('layouts.app')
@section('titre', 'Impayés par classe')
@section('contenu')
    <div class="entete-page"><div><h1>Impayés par classe</h1><div class="text-doux">Élèves dont les frais de scolarité ne sont pas réglés à jour.</div></div></div>
    @forelse ($parClasse as $classe => $eleves)
        <div class="bloc mb-3">
            <div class="bloc-entete"><h2 class="mb-0">{{ $classe }}</h2><span class="etat etat-alerte">{{ $eleves->count() }} élève(s)</span></div>
            <table class="table mb-0">
                <thead><tr><th>Élève</th><th>Responsable</th><th class="text-end">Reste à payer</th><th>Échéance</th></tr></thead>
                <tbody>@foreach ($eleves as $e)
                    <tr><td><a href="{{ route('ecole.show', $e) }}">{{ $e->nomComplet() }}</a></td>
                        <td>{{ $e->responsable->nomComplet() }} · <a href="tel:{{ $e->responsable->telephone }}">{{ $e->responsable->telephone }}</a></td>
                        <td class="text-end montant">{{ gnf($e->vente->resteAPayer()) }}</td>
                        <td>{{ $e->vente->echeance?->format('d/m/Y') }}@if ($e->vente->creditEnRetard())<span class="badge text-bg-danger ms-1">en retard</span>@endif</td></tr>
                @endforeach</tbody>
            </table>
        </div>
    @empty
        <div class="vide"><i class="bi bi-emoji-smile"></i>Aucun impayé : tous les élèves sont à jour.</div>
    @endforelse
@endsection
