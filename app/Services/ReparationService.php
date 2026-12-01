<?php

namespace App\Services;

use App\Exceptions\OperationRefusee;
use App\Models\Client;
use App\Models\JournalActivite;
use App\Models\Reparation;
use App\Models\User;
use App\Models\Vente;
use Illuminate\Support\Facades\DB;

/**
 * Prise en charge d'une réparation (Bloc 5 de docs/PROMPT_FINALISATION.md).
 *
 * La fiche suit son propre statut (reçu → diagnostic → en réparation → prêt → livré, ou annulé à tout moment
 * avant la livraison). Le devis, l'acompte et la facturation finale réutilisent entièrement le système de
 * devis existant : les pièces consommées sont des lignes de devis sur un vrai produit (le stock baisse
 * normalement à la facturation, comme pour n'importe quelle vente) ; la main d'œuvre est une ligne de devis
 * sur un produit « service » (prix libre, sans suivi de stock réel).
 */
class ReparationService
{
    private const TRANSITIONS = [
        'recu' => ['annule'],
        'diagnostic' => ['en_reparation', 'annule'],
        'en_reparation' => ['pret', 'diagnostic', 'annule'],
        'pret' => ['en_reparation', 'annule'],
    ];

    public function __construct(private DevisService $devis, private NumeroService $numeros)
    {
    }

    public function creer(array $d, User $auteur): Reparation
    {
        $client = ! empty($d['client_id']) ? (Client::find($d['client_id']) ?? throw new OperationRefusee('Client introuvable.')) : null;
        $r = Reparation::create([
            'numero' => $this->numeros->suivant('reparation', 'REP'),
            'client_id' => $client?->id, 'client_nom' => $client ? null : ($d['client_nom'] ?? null), 'client_telephone' => $d['client_telephone'] ?? null,
            'appareil' => $d['appareil'], 'numero_serie' => $d['numero_serie'] ?? null, 'panne' => $d['panne'],
            'garantie_jours' => $d['garantie_jours'] ?? null, 'user_id' => $auteur->id,
        ]);
        JournalActivite::noter('reparations', "Prise en charge {$r->numero} : {$r->appareil} de {$r->nomClient()}");

        return $r;
    }

    /** Devis de réparation (pièces + main d'œuvre), établi une fois le diagnostic fait. */
    public function etablirDevis(Reparation $r, array $lignes, bool $peutModifierPrix, User $auteur): Reparation
    {
        return DB::transaction(function () use ($r, $lignes, $peutModifierPrix, $auteur) {
            $r = Reparation::whereKey($r->id)->lockForUpdate()->firstOrFail();
            if ($r->devis_id) {
                throw new OperationRefusee('Cette réparation a déjà un devis : ajustez-le depuis la fiche devis, ou annulez la réparation pour recommencer.');
            }
            $devis = $this->devis->creer([
                'client_id' => $r->client_id, 'client_nom' => $r->client_nom, 'client_telephone' => $r->client_telephone,
                'lignes' => $lignes, 'note' => "Réparation {$r->numero} : {$r->appareil}", 'origine' => 'reparation',
            ], $peutModifierPrix, $auteur);
            $r->update(['devis_id' => $devis->id, 'statut' => 'diagnostic']);
            JournalActivite::noter('reparations', "Devis {$devis->numero} établi pour la réparation {$r->numero} : ".gnf($devis->total_ttc));

            return $r->fresh();
        });
    }

    public function changerStatut(Reparation $r, string $statut, ?string $notesDiagnostic, User $auteur): Reparation
    {
        return DB::transaction(function () use ($r, $statut, $notesDiagnostic, $auteur) {
            $r = Reparation::whereKey($r->id)->lockForUpdate()->firstOrFail();
            if ($statut === 'annule') {
                return $this->annulerInterne($r, $auteur);
            }
            if (! in_array($statut, self::TRANSITIONS[$r->statut] ?? [], true)) {
                throw new OperationRefusee("Impossible de passer de « {$r->libelleStatut()} » à « ".Reparation::STATUTS[$statut].' ».');
            }
            $d = ['statut' => $statut];
            if ($notesDiagnostic !== null) {
                $d['notes_diagnostic'] = $notesDiagnostic;
            }
            if ($statut === 'pret') {
                $d['pret_le'] = now();
            }
            $r->update($d);
            JournalActivite::noter('reparations', "Réparation {$r->numero} : {$r->libelleStatut()}".($statut === 'pret' ? ' — client à prévenir' : ''));

            return $r->fresh();
        });
    }

    /** Le client vient récupérer l'appareil et payer : transforme le devis en vente (réutilise la facturation existante). */
    public function facturer(Reparation $r, array $paiement, User $auteur): Vente
    {
        return DB::transaction(function () use ($r, $paiement, $auteur) {
            $r = Reparation::whereKey($r->id)->lockForUpdate()->firstOrFail();
            if (! $r->devis_id) {
                throw new OperationRefusee("Établissez d'abord le devis de cette réparation.");
            }
            if ($r->statut !== 'pret') {
                throw new OperationRefusee('Seule une réparation marquée « Prête » peut être facturée et livrée.');
            }
            $vente = $this->devis->convertir($r->devis, $paiement, $auteur);
            $r->update(['statut' => 'livre', 'livre_le' => now()]);
            JournalActivite::noter('reparations', "Réparation {$r->numero} livrée, facturée en vente {$vente->numero}");

            return $vente;
        });
    }

    private function annulerInterne(Reparation $r, User $auteur): Reparation
    {
        if (! $r->enCours()) {
            throw new OperationRefusee('Cette réparation est déjà '.mb_strtolower($r->libelleStatut()).'.');
        }
        if ($r->devis_id && $r->devis->statut === 'en_cours') {
            $this->devis->annuler($r->devis, 'especes', $auteur);
        }
        $r->update(['statut' => 'annule']);
        JournalActivite::noter('reparations', "Réparation {$r->numero} annulée");

        return $r->fresh();
    }

    public function messagePret(Reparation $r): string
    {
        $b = boutique();
        $montant = $r->devis ? ' Reste à payer au retrait : '.gnf($r->devis->resteAPayer()).'.' : '';

        return "Bonjour {$r->nomClient()},\n\nVotre {$r->appareil} est prêt chez {$b->nom} ({$r->numero}).{$montant}"
            ."\n\nMerci de passer le récupérer.\n{$b->nom}".($b->telephone ? " — {$b->telephone}" : '');
    }
}
