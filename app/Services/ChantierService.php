<?php

namespace App\Services;

use App\Exceptions\OperationRefusee;
use App\Models\Chantier;
use App\Models\Client;
use App\Models\JournalActivite;
use App\Models\SituationChantier;
use App\Models\User;
use App\Models\Vente;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Chantiers, avancement et situations de travaux (Bloc 5 de docs/PROMPT_FINALISATION.md, métier BTP).
 *
 * Chaque situation facture la part du marché correspondant à l'avancement depuis la situation
 * précédente, en vente normale (crédit possible). Si le client paie en plusieurs fois, l'échéancier
 * de cette vente réutilise tel quel le système existant (Echeanciers) — rien de nouveau à coder.
 */
class ChantierService
{
    public function __construct(private VenteService $ventes, private NumeroService $numeros)
    {
    }

    public function creer(array $d, User $auteur): Chantier
    {
        $client = ! empty($d['client_id']) ? (Client::find($d['client_id']) ?? throw new OperationRefusee('Client introuvable.'))
            : Client::create(['nom' => $d['client_nom'], 'telephone' => $d['client_telephone'] ?? null]);

        $chantier = Chantier::create(['numero' => $this->numeros->suivant('chantier', 'CH'), 'nom' => $d['nom'], 'client_id' => $client->id,
            'adresse' => $d['adresse'] ?? null, 'description' => $d['description'] ?? null, 'montant_marche' => $d['montant_marche'], 'user_id' => $auteur->id]);
        JournalActivite::noter('chantiers', "Chantier {$chantier->numero} ouvert : {$chantier->nom}, marché de ".gnf($chantier->montant_marche));

        return $chantier;
    }

    /** Enregistre le nouvel avancement cumulé et calcule la situation correspondante (pas encore facturée). */
    public function enregistrerSituation(Chantier $chantier, float $avancementPct, Carbon $date): SituationChantier
    {
        return DB::transaction(function () use ($chantier, $avancementPct, $date) {
            $chantier = Chantier::whereKey($chantier->id)->lockForUpdate()->firstOrFail();
            $precedent = $chantier->avancementActuel();
            if ($avancementPct <= $precedent) {
                throw new OperationRefusee("L'avancement doit être supérieur au précédent ({$precedent} %).");
            }
            if ($avancementPct > 100) {
                throw new OperationRefusee("L'avancement ne peut pas dépasser 100 %.");
            }
            $montantCumule = (int) round($chantier->montant_marche * $avancementPct / 100);
            $montant = $montantCumule - $chantier->totalFacture();
            if ($montant <= 0) {
                throw new OperationRefusee('Aucun montant supplémentaire à facturer pour cet avancement.');
            }
            $situation = SituationChantier::create(['chantier_id' => $chantier->id, 'numero_situation' => $chantier->situations()->count() + 1,
                'date' => $date, 'avancement_pct' => $avancementPct, 'montant_situation' => $montant]);
            JournalActivite::noter('chantiers', "Chantier {$chantier->numero} : situation n°{$situation->numero_situation}, avancement {$avancementPct} %, ".gnf($montant).' à facturer');

            return $situation;
        });
    }

    /** Facture la situation (produit de prestation, prix libre = montant de la situation). */
    public function facturerSituation(SituationChantier $situation, int $produitId, array $paiement, User $auteur): Vente
    {
        return DB::transaction(function () use ($situation, $produitId, $paiement, $auteur) {
            $situation = SituationChantier::whereKey($situation->id)->lockForUpdate()->firstOrFail();
            if ($situation->vente_id) {
                throw new OperationRefusee('Cette situation est déjà facturée.');
            }
            $chantier = $situation->chantier;
            $vente = $this->ventes->creer([
                'client_id' => $chantier->client_id,
                'lignes' => [['produit_id' => $produitId, 'quantite' => 1, 'prix_unitaire' => $situation->montant_situation]],
                'mode' => $paiement['mode'] ?? 'especes', 'montant_recu' => $paiement['montant_recu'] ?? null,
                'note' => "Chantier {$chantier->numero} — situation n°{$situation->numero_situation} ({$situation->avancement_pct} %)",
            ], true);
            $situation->update(['vente_id' => $vente->id]);
            JournalActivite::noter('chantiers', "Situation n°{$situation->numero_situation} de {$chantier->numero} facturée en vente {$vente->numero}");

            return $vente;
        });
    }
}
