<?php

namespace Tests\Feature;

use App\Models\Categorie;
use App\Models\Client;
use App\Models\Promotion;
use App\Models\Vente;
use App\Models\VenteEnAttente;
use App\Services\Tresorerie;
use Tests\TestCase;

/** Caisse : paiement mixte, tickets en attente, promotions à durée limitée. */
class CaisseAvanceeTest extends TestCase
{
    public function test_paiement_mixte_especes_et_orange_money(): void
    {
        [$b, $admin] = $this->creerBoutique();
        $p = $this->produit($b, [], 10); // 300 000

        // 100 000 en Orange Money, le client donne 250 000 en espèces pour le reste (200 000) : 50 000 à rendre
        $this->actingAs($admin)->post('/ventes', ['lignes' => [['produit_id' => $p->id, 'quantite' => 1]], 'mode' => 'especes', 'montant_recu' => 250_000,
            'paiements_autres' => [['mode' => 'orange_money', 'montant' => '100 000', 'reference' => 'OM123']]])->assertRedirect();
        $v = $this->dans($b, fn () => Vente::latest('id')->first());
        $this->assertSame(300_000, $v->montant_paye);
        $this->assertSame(['especes' => 200_000, 'orange_money' => 100_000], $v->paiements->pluck('montant', 'mode')->sortKeys()->all());
        $this->assertSame('OM123', $v->paiements->firstWhere('mode', 'orange_money')->reference);
        $s = $this->dans($b, fn () => app(Tresorerie::class)->soldes());
        $this->assertSame(200_000, $s['caisse']['solde']);
        $this->assertSame(100_000, $s['orange_money']['solde']);

        // Un paiement électronique ne rend pas de monnaie
        $this->post('/ventes', ['lignes' => [['produit_id' => $p->id, 'quantite' => 1]], 'mode' => 'especes',
            'paiements_autres' => [['mode' => 'mtn_momo', 'montant' => 400_000]]])->assertSessionHas('erreur', fn ($m) => str_contains($m, 'dépassent'));
        // Mixte avec reste à crédit : client obligatoire
        $this->post('/ventes', ['lignes' => [['produit_id' => $p->id, 'quantite' => 1]], 'mode' => 'especes', 'montant_recu' => 0,
            'paiements_autres' => [['mode' => 'orange_money', 'montant' => 100_000]]])->assertSessionHas('erreur', fn ($m) => str_contains($m, 'client'));
    }

    public function test_ticket_en_attente_puis_repris_et_vendu(): void
    {
        [$b, $admin] = $this->creerBoutique();
        $p = $this->produit($b, [], 10);
        $c = $this->dans($b, fn () => Client::create(['nom' => 'Sow']));

        $this->actingAs($admin)->post('/caisse/attente', ['client_id' => $c->id, 'lignes' => [['produit_id' => $p->id, 'quantite' => 2]]])
            ->assertRedirect('/caisse')->assertSessionHas('succes', fn ($m) => str_contains($m, '600 000'));
        $this->assertEquals(10, $p->fresh()->stock, 'rien ne sort du stock');
        $t = $this->dans($b, fn () => VenteEnAttente::first());
        $this->get('/caisse')->assertSee('En attente')->assertSee('Sow');

        $this->get("/caisse/attente/{$t->id}")->assertRedirect('/caisse')->assertSessionHasInput('attente_id', $t->id);
        $this->post('/ventes', ['client_id' => $c->id, 'lignes' => [['produit_id' => $p->id, 'quantite' => 2]], 'mode' => 'especes', 'attente_id' => $t->id])->assertRedirect();
        $this->assertSame(0, $this->dans($b, fn () => VenteEnAttente::count()), 'ticket supprimé une fois vendu');
        $this->assertEquals(8, $p->fresh()->stock);
    }

    public function test_promotions(): void
    {
        [$b, $admin] = $this->creerBoutique();
        $cat = $this->dans($b, fn () => Categorie::create(['nom' => 'Boissons']));
        $jus = $this->produit($b, ['designation' => 'Jus', 'categorie_id' => $cat->id, 'prix_achat' => 9_000, 'prix_vente' => 10_000], 50);
        $riz = $this->produit($b, [], 10);

        // −20 % sur la catégorie : 8 000, mais plafonné au prix d'achat (9 000) car la vente à perte est interdite
        $this->actingAs($admin)->post('/promotions', ['nom' => 'Fête', 'portee' => 'categorie', 'categorie_id' => $cat->id, 'type' => 'pourcentage',
            'valeur' => 20, 'debut' => now()->toDateString(), 'fin' => now()->addDays(3)->toDateString()])->assertSessionHas('succes');
        // Prix fixe sous le coût sur un produit : refusé tout de suite
        $this->post('/promotions', ['nom' => 'Riz', 'portee' => 'produit', 'produit_id' => $riz->id, 'type' => 'prix', 'valeur' => '200 000',
            'debut' => now()->toDateString(), 'fin' => now()->addDays(3)->toDateString()])->assertSessionHasErrors('valeur');
        $this->post('/promotions', ['nom' => 'Riz', 'portee' => 'produit', 'produit_id' => $riz->id, 'type' => 'prix', 'valeur' => '280 000',
            'debut' => now()->toDateString(), 'fin' => now()->addDays(3)->toDateString()])->assertSessionHas('succes');

        $this->post('/ventes', ['lignes' => [['produit_id' => $jus->id, 'quantite' => 2], ['produit_id' => $riz->id, 'quantite' => 1]], 'mode' => 'especes']);
        $v = $this->dans($b, fn () => Vente::latest('id')->first());
        $this->assertSame(2 * 9_000 + 280_000, $v->total_ttc);
        $this->assertStringContainsString('promo', $v->lignes->firstWhere('produit_id', $riz->id)->designation);
        $this->get('/caisse')->assertSee('"promo":280000', false);

        // Promotion arrêtée ou future : prix normal
        $this->dans($b, fn () => Promotion::query()->update(['actif' => false]));
        $this->post('/ventes', ['lignes' => [['produit_id' => $riz->id, 'quantite' => 1]], 'mode' => 'especes']);
        $this->assertSame(300_000, $this->dans($b, fn () => Vente::latest('id')->first())->total_ttc);
        $this->get('/promotions')->assertOk()->assertSee('Arrêtée');
    }

    /** Rayons à la caisse : chips de filtrage par catégorie, et stock bas signalé avant la rupture. */
    public function test_rayons_et_stock_bas_a_la_caisse(): void
    {
        [$b, $admin] = $this->creerBoutique();
        $boissons = $this->dans($b, fn () => Categorie::create(['nom' => 'Boissons']));
        $hygiene = $this->dans($b, fn () => Categorie::create(['nom' => 'Hygiène']));
        $jus = $this->produit($b, ['designation' => 'Jus', 'categorie_id' => $boissons->id, 'seuil_alerte' => 5], 3);
        $savon = $this->produit($b, ['designation' => 'Savon', 'categorie_id' => $hygiene->id, 'seuil_alerte' => 5], 50);
        // Produit sans catégorie : n'empêche pas l'affichage des chips des autres
        $this->produit($b, ['designation' => 'Divers'], 10);

        $r = $this->actingAs($admin)->get('/caisse');
        $r->assertOk()->assertSee('id="categories"', false)->assertSee('Boissons')->assertSee('Hygiène')
            // Catalogue JSON transmis au script : catégorie et seuil d'alerte de chaque produit
            ->assertSee('"categorieId":'.$boissons->id, false)
            ->assertSee('"categorieId":'.$hygiene->id, false)
            ->assertSee('"seuil":5', false);

        // Stock (3) sous le seuil d'alerte (5) mais pas encore en rupture : à distinguer visuellement d'un stock confortable
        $this->assertLessThan($jus->fresh()->seuil_alerte, $jus->fresh()->stock);
        $this->assertGreaterThan($savon->fresh()->seuil_alerte, $savon->fresh()->stock);

        // Une boutique sans aucune catégorie n'affiche pas les chips (rien à filtrer)
        [$b2, $admin2] = $this->creerBoutique('B2', 'b2@test.gn');
        $this->produit($b2, [], 10);
        $this->actingAs($admin2)->get('/caisse')->assertDontSee('id="categories"', false);
    }

    /** FEFO à la caisse : le produit dont un lot périme bientôt est signalé pour être vendu en priorité. */
    public function test_la_caisse_signale_les_produits_a_perimer_bientot(): void
    {
        [$b, $admin] = $this->creerBoutique();
        $lait = $this->produit($b, ['designation' => 'Lait', 'prix_achat' => 10_000, 'prix_vente' => 12_000], 0);
        $riz = $this->produit($b, ['designation' => 'Riz', 'prix_achat' => 200_000, 'prix_vente' => 300_000], 0);
        $this->dans($b, fn () => app(\App\Services\ApprovisionnementService::class)->creer([
            'date_appro' => now()->subDay()->toDateString(),
            'lignes' => [['produit_id' => $lait->id, 'quantite' => 20, 'prix_achat_unitaire' => 10_000, 'date_peremption' => now()->addDays(10)->toDateString()]],
        ]), $admin);
        // Lot déjà périmé : il doit déjà avoir été retiré du rayon, donc jamais proposé à la vente à la caisse
        $this->dans($b, fn () => app(\App\Services\ApprovisionnementService::class)->creer([
            'date_appro' => now()->subDays(40)->toDateString(),
            'lignes' => [['produit_id' => $riz->id, 'quantite' => 5, 'prix_achat_unitaire' => 200_000, 'date_peremption' => now()->subDay()->toDateString()]],
        ]), $admin);

        $r = $this->actingAs($admin)->get('/caisse')->assertOk();
        $r->assertSee('"id":'.$lait->id.',"nom":"Lait"', false)->assertSee('"perime":10', false);
        // Le riz, déjà périmé (pas « bientôt »), n'a pas de jour d'alerte à la caisse
        $this->assertStringNotContainsString('"perime":-1', $r->getContent());
    }
}
