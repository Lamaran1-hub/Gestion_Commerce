<?php

namespace App\Services;

use App\Exceptions\OperationRefusee;
use App\Models\CommandeTable;
use App\Models\JournalActivite;
use App\Models\TableRestaurant;
use App\Models\User;
use App\Models\Vente;
use Illuminate\Support\Facades\DB;

/**
 * Plan de salle et commandes par table (Bloc 5 de docs/PROMPT_FINALISATION.md, métier Restaurant / maquis).
 *
 * Une table ouverte n'est qu'une addition qui s'allonge au fil du service : comme un devis, aucun
 * mouvement de stock tant que ce n'est pas facturé. Le ticket cuisine n'imprime que les lignes pas
 * encore envoyées ; la facturation peut porter sur tout ou partie des lignes (addition partagée).
 */
class RestaurantService
{
    public function __construct(private VenteService $ventes)
    {
    }

    public function ouvrir(TableRestaurant $table, ?int $clientId, User $auteur): CommandeTable
    {
        if ($table->commandeOuverte) {
            return $table->commandeOuverte;
        }

        $c = CommandeTable::create(['table_restaurant_id' => $table->id, 'client_id' => $clientId, 'user_id' => $auteur->id]);
        JournalActivite::noter('restaurant', "Table {$table->nom} ouverte");

        return $c;
    }

    /** Ajoute des plats/boissons à l'addition en cours (prix catalogue, ou libre avec le droit de remise). */
    public function ajouterLignes(CommandeTable $c, array $lignes, bool $peutModifierPrix): CommandeTable
    {
        return DB::transaction(function () use ($c, $lignes, $peutModifierPrix) {
            if ($c->statut !== 'ouverte') {
                throw new OperationRefusee('Cette table est déjà facturée ou annulée.');
            }
            [$details] = $this->ventes->detaillerLignes(collect($lignes), null, $peutModifierPrix);
            foreach ($details as $d) {
                $c->lignes()->create(['produit_id' => $d['produit']->id, 'designation' => $d['designation'],
                    'quantite' => $d['quantite'], 'prix_unitaire' => $d['prix'], 'total' => $d['total']]);
            }
            JournalActivite::noter('restaurant', 'Table '.$c->table->nom.' : '.count($details).' ligne(s) ajoutée(s)');

            return $c->fresh('lignes');
        });
    }

    /** Lignes pas encore envoyées en cuisine : on les imprime, puis on les marque envoyées. */
    public function ticketCuisine(CommandeTable $c): \Illuminate\Support\Collection
    {
        return DB::transaction(function () use ($c) {
            $nouvelles = $c->lignes()->whereNull('envoyee_cuisine_le')->get();
            $c->lignes()->whereNull('envoyee_cuisine_le')->update(['envoyee_cuisine_le' => now()]);

            return $nouvelles;
        });
    }

    /**
     * Facture tout ou partie de l'addition (addition partagée) : crée une vente avec les lignes choisies.
     *
     * @param  int[]|null  $ligneIds  null = toutes les lignes pas encore facturées
     */
    public function facturer(CommandeTable $c, ?array $ligneIds, array $paiement, User $auteur): Vente
    {
        return DB::transaction(function () use ($c, $ligneIds, $paiement, $auteur) {
            $c = CommandeTable::whereKey($c->id)->lockForUpdate()->firstOrFail();
            if ($c->statut !== 'ouverte') {
                throw new OperationRefusee('Cette table est déjà facturée ou annulée.');
            }
            $lignes = $c->lignes()->whereNull('facturee_le')->when($ligneIds, fn ($q) => $q->whereIn('id', $ligneIds))->get();
            if ($lignes->isEmpty()) {
                throw new OperationRefusee('Aucune ligne à facturer.');
            }

            $vente = $this->ventes->creer([
                'client_id' => $c->client_id,
                'lignes' => $lignes->map(fn ($l) => ['produit_id' => $l->produit_id, 'quantite' => $l->quantite, 'prix_unitaire' => $l->prix_unitaire])->values()->all(),
                'mode' => $paiement['mode'] ?? 'especes',
                'montant_recu' => $paiement['montant_recu'] ?? null,
                'reference' => $paiement['reference'] ?? null,
                'note' => 'Table '.$c->table->nom,
            ], true);

            $c->lignes()->whereIn('id', $lignes->pluck('id'))->update(['facturee_le' => now(), 'vente_id' => $vente->id]);
            $termine = $c->lignes()->whereNull('facturee_le')->doesntExist();
            if ($termine) {
                $c->update(['statut' => 'facturee']);
            }
            JournalActivite::noter('restaurant', 'Table '.$c->table->nom.' : '.gnf($vente->total_ttc).' facturé'.($termine ? ', table libérée' : ' (addition partagée, table encore ouverte)'));

            return $vente;
        });
    }

    public function annuler(CommandeTable $c): void
    {
        if ($c->statut !== 'ouverte') {
            throw new OperationRefusee('Cette table est déjà facturée ou annulée.');
        }
        if ($c->lignes()->whereNotNull('facturee_le')->exists()) {
            throw new OperationRefusee("Une partie de l'addition est déjà facturée : impossible d'annuler la table entière.");
        }
        $c->update(['statut' => 'annulee']);
        JournalActivite::noter('restaurant', 'Table '.$c->table->nom.' : commande annulée, table libérée');
    }
}
