<?php

namespace Tests\Feature;

use App\Models\Fournisseur;
use App\Services\ImportFactureIa;
use Tests\TestCase;

/** Bloc 8 de docs/PROMPT_FINALISATION.md : import de produits depuis une facture fournisseur (étape IA, optionnelle). */
class ImportFactureTest extends TestCase
{
    public function test_desactivee_sans_cle_api(): void
    {
        [$b, $admin] = $this->creerBoutique();
        config(['services.anthropic.key' => null]);

        $this->actingAs($admin)->get('/approvisionnements/import-ia')
            ->assertOk()->assertDontSee('Analyser le document')->assertSee("n'est pas activé", false);
        $this->actingAs($admin)->post('/approvisionnements/import-ia/apercu')->assertNotFound();
    }

    public function test_les_lignes_extraites_sont_rapprochees_du_catalogue(): void
    {
        [$b, $admin] = $this->creerBoutique();
        $riz = $this->produit($b, ['designation' => 'Riz parfumé 25 kg', 'prix_achat' => 250_000], 10);
        $this->dans($b, fn () => Fournisseur::create(['nom' => 'Sodeci Import']));

        $resultat = $this->dans($b, fn () => app(ImportFactureIa::class)->correspondre([
            'fournisseur' => 'Sodeci Import',
            'date_facture' => '2026-11-20',
            'lignes' => [
                ['designation' => 'Riz parfumé 25 kg', 'quantite' => 20, 'prix_unitaire' => 260_000],   // exact
                ['designation' => 'riz  parfume 25kg', 'quantite' => 5, 'prix_unitaire' => null],       // quasi-identique (accents/espaces)
                ['designation' => 'Produit totalement inconnu', 'quantite' => 3, 'prix_unitaire' => 15_000],
            ],
        ]), $admin);

        $this->assertNotNull($resultat['fournisseur_id']);
        $this->assertCount(2, $resultat['lignes']);
        $this->assertSame($riz->id, $resultat['lignes'][0]['produit_id']);
        $this->assertSame(20.0, $resultat['lignes'][0]['quantite']);
        $this->assertSame(260_000, $resultat['lignes'][0]['prix_achat_unitaire']);
        $this->assertSame($riz->id, $resultat['lignes'][1]['produit_id']);
        $this->assertSame(250_000, $resultat['lignes'][1]['prix_achat_unitaire']);   // prix non lu : reprend le prix d'achat actuel
        $this->assertCount(1, $resultat['non_reconnues']);
        $this->assertSame('Produit totalement inconnu', $resultat['non_reconnues'][0]['designation']);
    }

    public function test_le_formulaire_de_reception_est_prerempli_depuis_la_facture_importee(): void
    {
        [$b, $admin] = $this->creerBoutique();
        $riz = $this->produit($b, ['designation' => 'Riz parfumé 25 kg'], 10);
        session(['import_facture_ia' => [
            'fournisseur_id' => null, 'fournisseur_nom' => 'Fournisseur Inconnu Sarl', 'date_facture' => null,
            'lignes' => [['produit_id' => $riz->id, 'quantite' => 7, 'prix_achat_unitaire' => 270_000]],
            'non_reconnues' => [['designation' => 'Savon en gros', 'quantite' => 2.0, 'prix_unitaire' => 30_000]],
        ]]);

        $reponse = $this->actingAs($admin)->get('/approvisionnements/create')->assertOk();
        $reponse->assertSee('Lignes proposées à partir du document importé')
            ->assertSee('Fournisseur Inconnu Sarl')
            ->assertSee('Savon en gros')
            ->assertSee((string) $riz->id, false);
    }
}
