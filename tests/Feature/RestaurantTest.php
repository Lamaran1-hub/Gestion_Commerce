<?php

namespace Tests\Feature;

use App\Models\TableRestaurant;
use Tests\TestCase;

/** Bloc 5 de docs/PROMPT_FINALISATION.md — écrans par métier, quatrième métier : Restaurant / maquis. */
class RestaurantTest extends TestCase
{
    private function boutiqueRestaurant(): array
    {
        [$b, $admin] = $this->creerBoutique();
        $b->update(['secteur' => 'Restaurant / maquis']);

        return [$b->fresh(), $admin];
    }

    public function test_plan_de_salle_invisible_hors_secteur_restaurant(): void
    {
        [$b, $admin] = $this->creerBoutique('Pharmacie Test');
        $b->update(['secteur' => 'Pharmacie']);

        $this->actingAs($admin)->get('/tables')->assertNotFound();
    }

    public function test_ouvrir_une_table_ajouter_des_plats_et_facturer(): void
    {
        [$b, $admin] = $this->boutiqueRestaurant();
        $table = $this->dans($b, fn () => TableRestaurant::create(['nom' => 'Table 5', 'capacite' => 4]));
        $riz = $this->produit($b, ['designation' => 'Riz gras', 'prix_achat' => 8_000, 'prix_vente' => 15_000], 30);
        $boisson = $this->produit($b, ['designation' => 'Jus de bissap', 'prix_achat' => 1_000, 'prix_vente' => 3_000], 50);

        // Visiter la fiche ouvre automatiquement la table pour qui peut vendre
        $this->actingAs($admin)->get("/tables/{$table->id}")->assertOk()->assertSee('Occupée')->assertSee('Table 5', false);
        $commande = $table->fresh()->commandeOuverte;
        $this->assertNotNull($commande);

        $this->actingAs($admin)->post("/tables-commandes/{$commande->id}/lignes", [
            'lignes' => [['produit_id' => $riz->id, 'quantite' => 2], ['produit_id' => $boisson->id, 'quantite' => 3]],
        ])->assertRedirect();
        $commande = $commande->fresh('lignes');
        $this->assertSame(2 * 15_000 + 3 * 3_000, $commande->total());
        // Pas de sortie de stock tant que ce n'est qu'une commande en cours
        $this->assertSame(30.0, $riz->fresh()->stock);

        $vente = $this->actingAs($admin)->post("/tables-commandes/{$commande->id}/facturer", ['mode' => 'especes']);
        $vente->assertRedirect();
        $this->assertSame(47.0, $boisson->fresh()->stock);
        $this->assertSame('facturee', $commande->fresh()->statut);
        $this->assertNull($table->fresh()->commandeOuverte);
    }

    public function test_ticket_cuisine_imprime_seulement_les_lignes_nouvelles(): void
    {
        [$b, $admin] = $this->boutiqueRestaurant();
        $table = $this->dans($b, fn () => TableRestaurant::create(['nom' => 'Table 2']));
        $plat = $this->produit($b, ['designation' => 'Poulet yassa'], 20);

        $this->actingAs($admin)->get("/tables/{$table->id}");
        $commande = $table->fresh()->commandeOuverte;
        $this->actingAs($admin)->post("/tables-commandes/{$commande->id}/lignes", ['lignes' => [['produit_id' => $plat->id, 'quantite' => 1]]]);

        $premier = $this->actingAs($admin)->post("/tables-commandes/{$commande->id}/ticket-cuisine");
        $premier->assertOk()->assertSee('Poulet yassa');

        // Une deuxième impression sans nouvelle ligne : rien à préparer
        $second = $this->actingAs($admin)->post("/tables-commandes/{$commande->id}/ticket-cuisine");
        $second->assertOk()->assertSee('Rien de nouveau à préparer')->assertDontSee('Poulet yassa');
    }

    public function test_addition_partagee_facture_seulement_les_lignes_cochees(): void
    {
        [$b, $admin] = $this->boutiqueRestaurant();
        $table = $this->dans($b, fn () => TableRestaurant::create(['nom' => 'Table 9']));
        $p1 = $this->produit($b, ['designation' => 'Plat A', 'prix_achat' => 5_000, 'prix_vente' => 10_000], 20);
        $p2 = $this->produit($b, ['designation' => 'Plat B', 'prix_achat' => 8_000, 'prix_vente' => 20_000], 20);

        $this->actingAs($admin)->get("/tables/{$table->id}");
        $commande = $table->fresh()->commandeOuverte;
        $this->actingAs($admin)->post("/tables-commandes/{$commande->id}/lignes", [
            'lignes' => [['produit_id' => $p1->id, 'quantite' => 1], ['produit_id' => $p2->id, 'quantite' => 1]],
        ]);
        $commande = $commande->fresh('lignes');
        $ligneA = $commande->lignes->firstWhere('designation', 'Plat A');

        // Un convive part et paie seulement son plat
        $this->actingAs($admin)->post("/tables-commandes/{$commande->id}/facturer", ['mode' => 'especes', 'ligne_ids' => [$ligneA->id]])->assertRedirect();

        $commande = $commande->fresh('lignes');
        $this->assertSame('ouverte', $commande->statut);   // la table reste ouverte pour les autres
        $this->assertSame(20_000, $commande->resteAFacturer());
        $this->assertNotNull($table->fresh()->commandeOuverte);
    }

    public function test_impossible_dajouter_des_lignes_a_une_table_facturee(): void
    {
        [$b, $admin] = $this->boutiqueRestaurant();
        $table = $this->dans($b, fn () => TableRestaurant::create(['nom' => 'Table 1']));
        $p = $this->produit($b, [], 10);
        $this->actingAs($admin)->get("/tables/{$table->id}");
        $commande = $table->fresh()->commandeOuverte;
        $this->actingAs($admin)->post("/tables-commandes/{$commande->id}/lignes", ['lignes' => [['produit_id' => $p->id, 'quantite' => 1]]]);
        $this->actingAs($admin)->post("/tables-commandes/{$commande->id}/facturer", ['mode' => 'especes']);

        $this->actingAs($admin)->post("/tables-commandes/{$commande->id}/lignes", ['lignes' => [['produit_id' => $p->id, 'quantite' => 1]]])
            ->assertSessionHas('erreur');
    }
}
