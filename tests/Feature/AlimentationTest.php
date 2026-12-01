<?php

namespace Tests\Feature;

use App\Services\VenteService;
use Tests\TestCase;

/**
 * Bloc 5 de docs/PROMPT_FINALISATION.md — écrans par métier, troisième métier : Alimentation.
 * Les produits au poids (quantité décimale) et les alertes de péremption existaient déjà ; seul le
 * décodage des codes-barres « balance » (poids intégré au code) manquait, côté caisse (JS).
 */
class AlimentationTest extends TestCase
{
    public function test_decodage_code_balance_actif_seulement_en_secteur_alimentation(): void
    {
        [$b, $admin] = $this->creerBoutique();
        $b->update(['secteur' => 'Alimentation / épicerie']);
        $this->assertSame('alimentation', $b->fresh()->secteurCle());

        $this->actingAs($admin)->get('/caisse')->assertSee('metierAlimentation = true', false);
    }

    public function test_decodage_code_balance_inactif_hors_secteur_alimentation(): void
    {
        [$b, $admin] = $this->creerBoutique('Quincaillerie Test');
        $b->update(['secteur' => 'Quincaillerie']);
        $this->assertNull($b->fresh()->secteurCle());

        $this->actingAs($admin)->get('/caisse')->assertSee('metierAlimentation = false', false);
    }

    public function test_vente_au_poids_avec_quantite_decimale(): void
    {
        [$b, $admin] = $this->creerBoutique();
        $b->update(['secteur' => 'Alimentation']);
        $tomates = $this->produit($b, ['designation' => 'Tomates', 'unite' => 'kg', 'prix_achat' => 5_000, 'prix_vente' => 8_000], 50);

        $vente = $this->dans($b, fn () => app(VenteService::class)->creer(['mode' => 'especes', 'montant_recu' => 10_000,
            'lignes' => [['produit_id' => $tomates->id, 'quantite' => 0.75]]]), $admin);

        $this->assertSame((int) round(8_000 * 0.75), $vente->total_ttc);
        $this->assertSame(50 - 0.75, $tomates->fresh()->stock);
    }
}
