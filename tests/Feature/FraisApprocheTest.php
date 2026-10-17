<?php

namespace Tests\Feature;

use App\Models\Approvisionnement;
use App\Models\Depense;
use App\Models\LigneApprovisionnement;
use App\Services\ApprovisionnementService;
use App\Services\CaisseService;
use Tests\TestCase;

/** Frais d'approche : répartis sur les produits reçus, ils font le coût de revient ; payés comme dépenses, comptés une seule fois. */
class FraisApprocheTest extends TestCase
{
    public function test_repartition_cout_de_revient_caisse_et_benefice(): void
    {
        [$b, $admin] = $this->creerBoutique();
        $riz = $this->produit($b, ['designation' => 'Riz 50 kg', 'prix_achat' => 300_000, 'prix_vente' => 400_000], 0);
        $huile = $this->produit($b, ['designation' => 'Huile 20 L', 'unite' => 'bidon', 'prix_achat' => 100_000, 'prix_vente' => 150_000], 0);
        $this->actingAs($admin)->post('/caisse/fond', ['montant' => '500 000']);

        // 10 sacs à 300 000 (3 000 000) + 10 bidons à 100 000 (1 000 000) ; 400 000 de frais répartis à la valeur : 300 000 et 100 000
        $this->post('/approvisionnements', [
            'date_appro' => now()->toDateString(),
            'lignes' => [
                ['produit_id' => $riz->id, 'quantite' => 10, 'prix_achat_unitaire' => '300 000', 'date_peremption' => now()->addYear()->toDateString()],
                ['produit_id' => $huile->id, 'quantite' => 10, 'prix_achat_unitaire' => '100 000'],
            ],
            'frais' => [['libelle' => 'Transport', 'montant' => '250 000', 'mode' => 'especes'], ['libelle' => 'Dédouanement', 'montant' => '150 000', 'mode' => 'orange_money'], ['libelle' => '', 'montant' => '']],
            'repartition_frais' => 'valeur',
        ])->assertSessionHas('succes');

        $appro = $this->dans($b, fn () => Approvisionnement::sole());
        $this->assertSame([4_000_000, 400_000, 'valeur'], [$appro->total, $appro->frais, $appro->repartition_frais]);
        $this->assertSame([300_000, 100_000], $this->dans($b, fn () => LigneApprovisionnement::orderBy('id')->pluck('frais')->all()));
        // Coût de revient : 330 000 le sac, 110 000 le bidon ; la date de péremption saisie est bien gardée
        $this->assertSame([330_000, 110_000], [$riz->fresh()->prix_achat, $huile->fresh()->prix_achat]);
        $this->assertNotNull($this->dans($b, fn () => LigneApprovisionnement::where('produit_id', $riz->id)->value('date_peremption')));

        // Le fournisseur n'est dû que de la marchandise ; les frais sont deux dépenses rattachées, dont 250 000 sortis du tiroir
        $this->assertSame(4_000_000, $appro->montant_paye);
        $this->assertSame([250_000, 150_000], $this->dans($b, fn () => Depense::where('approvisionnement_id', $appro->id)->orderBy('id')->pluck('montant')->all()));
        $this->assertSame(250_000, $this->dans($b, fn () => app(CaisseService::class)->bilan($admin, now()))['depenses_especes']);
        $this->get("/approvisionnements/{$appro->id}")->assertSee('Frais d\'approche (répartis à la valeur)', false)
            ->assertSee('330 000 GNF')->assertSee('dont frais 300 000 GNF')->assertSee('Coût de revient total')->assertSee('Dédouanement');

        // Bénéfice : les frais ne sont pas des charges en plus (déjà dans le coût des marchandises)
        $this->post('/depenses', ['motif' => 'Loyer', 'categorie' => 'Loyer', 'montant' => '50 000', 'mode' => 'orange_money', 'date_depense' => now()->toDateString()]);
        $this->post('/ventes', ['lignes' => [['produit_id' => $riz->id, 'quantite' => 1]], 'mode' => 'especes']);
        $this->get('/tableau-de-bord')->assertViewHas('i', fn ($i) => $i['depenses'] === 50_000 && $i['benefice'] === $i['marge'] - 50_000
            && $i['marge'] === 400_000 - 330_000);

        // Les dépenses de frais ne se modifient pas depuis la page Dépenses
        $frais = $this->dans($b, fn () => Depense::where('approvisionnement_id', $appro->id)->first());
        $this->delete("/depenses/{$frais->id}")->assertSessionHas('erreur', fn ($m) => str_contains($m, 'déjà comptés dans le coût d\'achat'));
    }

    public function test_repartition_a_la_quantite_et_arrondi(): void
    {
        // 100 001 GNF sur 3 lignes de 1, 1 et 1 unités (en unités de base) : 33 333, 33 333, 33 335
        $this->assertSame([33_333, 33_333, 33_335], ApprovisionnementService::repartirFrais(100_001,
            [['valeur' => 10, 'quantite' => 1], ['valeur' => 500, 'quantite' => 1], ['valeur' => 0, 'quantite' => 1]], 'quantite'));
        // Marchandise offerte (valeur 0) : répartie à la quantité
        $this->assertSame([10_000, 30_000], ApprovisionnementService::repartirFrais(40_000, [['valeur' => 0, 'quantite' => 1], ['valeur' => 0, 'quantite' => 3]], 'valeur'));
        $this->assertSame([0, 0], ApprovisionnementService::repartirFrais(0, [['valeur' => 5, 'quantite' => 1], ['valeur' => 5, 'quantite' => 1]], 'valeur'));

        // Les frais qui font passer le coût au-dessus du prix de vente sont signalés
        [$b, $admin] = $this->creerBoutique();
        $p = $this->produit($b, ['designation' => 'Ciment', 'prix_achat' => 80_000, 'prix_vente' => 85_000], 0);
        $this->actingAs($admin)->post('/approvisionnements', ['date_appro' => now()->toDateString(),
            'lignes' => [['produit_id' => $p->id, 'quantite' => 10, 'prix_achat_unitaire' => '80 000']],
            'frais' => [['libelle' => 'Transport', 'montant' => '100 000', 'mode' => 'orange_money']]])
            ->assertSessionHas('erreur', fn ($m) => str_contains($m, 'le coût d\'achat (90 000 GNF) dépasse le prix de vente'));
        $this->assertSame(0, $this->dans($b, fn () => Depense::count()));
    }
}
