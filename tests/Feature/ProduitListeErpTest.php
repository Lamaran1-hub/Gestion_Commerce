<?php

namespace Tests\Feature;

use App\Models\HistoriquePrix;
use App\Models\Produit;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Bloc 1 de docs/PROMPT_FINALISATION.md : liste des produits niveau ERP. */
class ProduitListeErpTest extends TestCase
{
    public function test_filtre_par_colonne(): void
    {
        [$b, $admin] = $this->creerBoutique();
        $riz = $this->produit($b, ['designation' => 'Riz 25 kg', 'code_barre' => '1111111111'], 10);
        $this->produit($b, ['designation' => 'Savon', 'code_barre' => '2222222222', 'achat_actif' => false], 5);

        $this->actingAs($admin);
        $this->get('/produits?libelle=Riz')->assertSee('Riz 25 kg')->assertDontSee('Savon');
        $this->get('/produits?code=1111111111')->assertSee('Riz 25 kg')->assertDontSee('Savon');
        $this->get('/produits?ref='.$riz->id)->assertSee('Riz 25 kg')->assertDontSee('Savon');
        $this->get('/produits?etat_achat=0')->assertSee('Savon')->assertDontSee('Riz 25 kg');
        $this->get('/produits?etat_achat=1')->assertSee('Riz 25 kg')->assertDontSee('Savon');
    }

    public function test_tri_refuse_sur_colonne_inconnue(): void
    {
        [$b, $admin] = $this->creerBoutique();
        $this->produit($b, ['designation' => 'Alpha']);
        $this->produit($b, ['designation' => 'Beta']);
        $this->produit($b, ['designation' => 'Gamma']);

        $reponse = $this->actingAs($admin)->get('/produits?tri=motdepasse&dir=asc');
        $reponse->assertOk();
        $reponse->assertSeeInOrder(['Alpha', 'Beta', 'Gamma']);
    }

    public function test_action_groupee_sur_un_produit_d_une_autre_boutique_rejetee(): void
    {
        [$a, $adminA] = $this->creerBoutique('Boutique A', 'a@test.gn');
        [$b, $adminB] = $this->creerBoutique('Boutique B', 'b@test.gn');
        $produitA = $this->produit($a, [], 0);
        $produitB = $this->produit($b, [], 0);

        $this->actingAs($adminB)->post('/produits/actions-groupees', [
            'produits' => [$produitA->id, $produitB->id],
            'action' => 'hors_vente',
        ])->assertNotFound();

        $this->assertTrue(Produit::withoutGlobalScopes()->find($produitA->id)->actif, 'le produit de A ne doit pas avoir été modifié');
    }

    public function test_action_groupee_mise_hors_vente(): void
    {
        [$b, $admin] = $this->creerBoutique();
        $p1 = $this->produit($b, [], 0);
        $p2 = $this->produit($b, ['designation' => 'Autre produit'], 0);

        $this->actingAs($admin)->post('/produits/actions-groupees', [
            'produits' => [$p1->id, $p2->id],
            'action' => 'hors_vente',
        ])->assertSessionHas('succes');

        $this->assertFalse($p1->fresh()->actif);
        $this->assertFalse($p2->fresh()->actif);
    }

    public function test_ajustement_de_prix_groupe_est_trace(): void
    {
        [$b, $admin] = $this->creerBoutique();
        $p = $this->produit($b, ['prix_achat' => 1000, 'prix_vente' => 2000], 0);

        $this->actingAs($admin)->post('/produits/actions-groupees', [
            'produits' => [$p->id],
            'action' => 'prix',
            'pourcentage' => 10,
        ])->assertSessionHas('succes');

        $p->refresh();
        $this->assertEquals(2200, $p->prix_vente);
        $this->assertDatabaseHas('historique_prix', [
            'produit_id' => $p->id, 'champ' => 'prix_vente', 'ancien' => 2000, 'nouveau' => 2200,
        ]);
        $this->assertStringContainsString('Action groupée', HistoriquePrix::where('produit_id', $p->id)->latest('id')->first()->origine);
    }

    public function test_action_groupee_refuse_de_vendre_a_perte(): void
    {
        [$b, $admin] = $this->creerBoutique();
        $p = $this->produit($b, ['prix_achat' => 1000, 'prix_vente' => 1050], 0);

        $this->actingAs($admin)->post('/produits/actions-groupees', [
            'produits' => [$p->id],
            'action' => 'prix',
            'pourcentage' => -20,
        ]);

        $this->assertEquals(1050, $p->fresh()->prix_vente, 'baisser sous le prix d\'achat doit être ignoré, pas appliqué à perte');
    }

    public function test_preferences_affichage_memorisees(): void
    {
        [$b, $admin] = $this->creerBoutique();
        $this->produit($b);

        $this->actingAs($admin)->post('/produits/preferences', [
            'par_page' => 50,
            'colonnes' => ['code_barre', 'seuil_alerte'],
        ])->assertSessionHas('succes');

        $this->assertEquals(['par_page' => 50, 'colonnes' => ['code_barre', 'seuil_alerte']], $admin->fresh()->preference('produits'));
    }

    public function test_export_csv_contient_les_produits_filtres(): void
    {
        [$b, $admin] = $this->creerBoutique();
        $this->produit($b, ['designation' => 'Riz 25 kg']);

        $reponse = $this->actingAs($admin)->get('/produits/export/csv');
        $reponse->assertOk();
        $this->assertStringContainsString('Riz 25 kg', $reponse->streamedContent());
    }

    public function test_performance_a_2500_produits(): void
    {
        [$b, $admin] = $this->creerBoutique();
        $lignes = [];
        for ($i = 0; $i < 2500; $i++) {
            $lignes[] = ['boutique_id' => $b->id, 'designation' => 'Produit '.$i, 'code_barre' => 'CB'.$i, 'unite' => 'pièce',
                'prix_achat' => 1000, 'prix_vente' => 1500, 'stock' => 10, 'created_at' => now(), 'updated_at' => now()];
        }
        Produit::insert($lignes);

        $debut = microtime(true);
        $this->actingAs($admin)->get('/produits')->assertOk();
        $duree = microtime(true) - $debut;

        $this->assertLessThan(3.0, $duree, 'la liste des produits doit rester rapide à 2 500 produits');
    }

    public function test_la_photo_du_produit_est_reduite_et_convertie_en_webp(): void
    {
        // Performance des pages (vitrine en ligne) : les photos de produits téléversées, parfois lourdes,
        // sont ramenées à une taille raisonnable et au format WebP (jamais exportées en Excel/PDF)
        Storage::fake('public');
        [, $admin] = $this->creerBoutique();

        $this->actingAs($admin)->post('/produits', [
            'designation' => 'Tôle ondulée', 'unite' => 'pièce', 'prix_achat' => '50000', 'prix_vente' => '65000',
            'image' => UploadedFile::fake()->image('produit.jpg', 2400, 1800),
        ])->assertSessionHas('succes');

        $produit = Produit::where('designation', 'Tôle ondulée')->first();
        $this->assertStringEndsWith('.webp', $produit->image);
        Storage::disk('public')->assertExists($produit->image);
        [$largeur, $hauteur] = getimagesize(Storage::disk('public')->path($produit->image));
        $this->assertLessThanOrEqual(1000, max($largeur, $hauteur));
    }
}
