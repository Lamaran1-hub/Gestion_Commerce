<?php

namespace App\Services;

use App\Exceptions\OperationRefusee;
use App\Models\Client;
use App\Models\Eleve;
use App\Models\JournalActivite;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Élèves, classes et frais de scolarité (Bloc 5 de docs/PROMPT_FINALISATION.md, métier École).
 *
 * Les frais d'un élève sont une vente à crédit normale (le parent est un client comme un autre,
 * relançable), dont l'échéancier réutilise tel quel le système existant (Echeanciers) pour répartir
 * les frais en tranches mensuelles. Rien de nouveau côté paiement ou crédit.
 */
class EcoleService
{
    public function __construct(private VenteService $ventes, private Echeanciers $echeanciers)
    {
    }

    /** Inscrit un élève et établit ses frais, avec un échéancier mensuel. */
    public function inscrire(array $d): Eleve
    {
        return DB::transaction(function () use ($d) {
            $client = ! empty($d['client_id']) ? (Client::find($d['client_id']) ?? throw new OperationRefusee('Responsable introuvable.'))
                : Client::create(['nom' => $d['parent_nom'], 'telephone' => $d['parent_telephone'] ?? null]);

            $eleve = Eleve::create(['classe_ecole_id' => $d['classe_ecole_id'], 'client_id' => $client->id,
                'nom' => $d['nom'], 'prenom' => $d['prenom'] ?? null, 'date_naissance' => $d['date_naissance'] ?? null]);

            $vente = $this->ventes->creer(['client_id' => $client->id, 'mode' => 'especes', 'montant_recu' => 0,
                'lignes' => [['produit_id' => $d['produit_id'], 'quantite' => 1, 'prix_unitaire' => $d['montant']]],
                'note' => 'Frais de scolarité : '.$eleve->nomComplet()], true);

            $this->echeanciers->etablir($vente, (int) $d['tranches'], Carbon::parse($d['premiere_echeance']), 'mois');
            $eleve->update(['vente_id' => $vente->id]);
            JournalActivite::noter('ecole', "Inscription de {$eleve->nomComplet()} : ".gnf($vente->total_ttc).' en '.$d['tranches'].' mensualités');

            return $eleve->fresh();
        });
    }

    /** Nouvelle année scolaire : nouveaux frais pour un élève déjà enregistré. */
    public function renouveler(Eleve $eleve, array $d): Eleve
    {
        return DB::transaction(function () use ($eleve, $d) {
            if ($eleve->vente && $eleve->vente->resteAPayer() > 0) {
                throw new OperationRefusee('Les frais en cours ne sont pas encore soldés.');
            }
            $vente = $this->ventes->creer(['client_id' => $eleve->client_id, 'mode' => 'especes', 'montant_recu' => 0,
                'lignes' => [['produit_id' => $d['produit_id'], 'quantite' => 1, 'prix_unitaire' => $d['montant']]],
                'note' => 'Frais de scolarité : '.$eleve->nomComplet()], true);
            $this->echeanciers->etablir($vente, (int) $d['tranches'], Carbon::parse($d['premiere_echeance']), 'mois');
            $eleve->update(['vente_id' => $vente->id]);
            JournalActivite::noter('ecole', 'Renouvellement de '.$eleve->nomComplet().' : '.gnf($vente->total_ttc).' en '.$d['tranches'].' mensualités');

            return $eleve->fresh();
        });
    }
}
