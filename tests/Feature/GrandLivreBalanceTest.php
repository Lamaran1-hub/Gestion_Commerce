<?php

namespace Tests\Feature;

use App\Models\Depense;
use App\Services\VenteService;
use Tests\TestCase;

/**
 * Grand livre et balance générale (SYSCOHADA), construits sur le même journal en partie double que le rapport
 * « Écritures comptables » (voir ArchivesPlanningComptaTest::test_ecritures_comptables_equilibrees).
 */
class GrandLivreBalanceTest extends TestCase
{
    public function test_balance_et_grand_livre_avec_solde_reporte(): void
    {
        [$b, $admin] = $this->creerBoutique();
        $p = $this->produit($b, [], 20); // prix de vente 300 000

        // Mois précédent : une vente en espèces (401/701 non concernés, pas de TVA) → débite 571, crédite 701
        $this->travelTo(now()->subMonthNoOverflow()->startOfMonth()->addDays(3));
        $this->dans($b->fresh(), fn () => app(VenteService::class)->creer(['lignes' => [['produit_id' => $p->id, 'quantite' => 1]], 'mode' => 'especes']), $admin);
        $this->travelBack();

        // Ce mois-ci : une dépense (loyer) en espèces → débite 622, crédite 571
        $this->dans($b->fresh(), fn () => Depense::create(['motif' => 'Loyer', 'categorie' => 'Loyer', 'montant' => 50_000, 'mode' => 'especes',
            'date_depense' => now()->toDateString(), 'user_id' => $admin->id]));

        $du = now()->startOfMonth()->format('Y-m-d');
        $au = now()->format('Y-m-d');

        // Balance générale de ce mois : 571 a un solde reporté de 300 000 (vente du mois dernier), diminué des 50 000 de loyer
        $r = $this->actingAs($admin->fresh())->get("/rapports/balance/ecran?du={$du}&au={$au}")->assertOk();
        $r->assertSee('571')->assertSee('622')->assertSee('701');
        $html = $r->getContent();
        // Le compte 571 (trésorerie) : solde reporté 300 000, crédit 50 000, solde final 250 000
        $this->assertMatchesRegularExpression('/571.*?300 000 GNF.*?0 GNF.*?50 000 GNF.*?250 000 GNF/su', $html);
        // Le compte 701 (ventes), sans mouvement ce mois-ci, garde son solde reporté de -300 000 (crédit du mois dernier)
        $this->assertMatchesRegularExpression('/701.*?-300 000 GNF/su', $html);
        // Équilibre : total des débits = total des crédits, et les soldes reportés/finaux retombent à zéro sur l'ensemble des comptes
        preg_match('#Total</td>.*?(-?\d[\d\s ]*) GNF.*?(-?\d[\d\s ]*) GNF.*?(-?\d[\d\s ]*) GNF.*?(-?\d[\d\s ]*) GNF#su', $html, $m);
        $this->assertNotEmpty($m, 'ligne de total de la balance');
        $this->assertSame('0', preg_replace('/\D/u', '', $m[1]) ?: '0', 'solde reporté total = 0');
        $this->assertSame(preg_replace('/\D/u', '', $m[2]), preg_replace('/\D/u', '', $m[3]), 'total débit = total crédit');
        $this->assertSame('0', preg_replace('/\D/u', '', $m[4]) ?: '0', 'solde final total = 0');

        // Grand livre du compte 571 : la ligne « Solde reporté » affiche 300 000, puis le mouvement du loyer amène le solde à 250 000
        $r = $this->get("/rapports/grand-livre/ecran?du={$du}&au={$au}")->assertOk();
        $r->assertSee('Solde reporté')->assertSee('Total 571')->assertSee('Total 622');
        $this->assertMatchesRegularExpression('/Solde report.*?571.*?300 000 GNF/su', $r->getContent());

        $this->get("/rapports/balance/excel?du={$du}&au={$au}")->assertOk()->assertDownload();
        $this->get("/rapports/grand-livre/excel?du={$du}&au={$au}")->assertOk()->assertDownload();
    }

    public function test_compte_sans_historique_na_pas_de_solde_reporte(): void
    {
        [$b, $admin] = $this->creerBoutique();
        $p = $this->produit($b, [], 5);
        $this->dans($b->fresh(), fn () => app(VenteService::class)->creer(['lignes' => [['produit_id' => $p->id, 'quantite' => 1]], 'mode' => 'especes']), $admin);

        $du = now()->startOfMonth()->toDateString();
        $au = now()->toDateString();
        $html = $this->actingAs($admin)->get("/rapports/balance/ecran?du={$du}&au={$au}")->assertOk()->getContent();
        // Premier mois d'activité : aucun compte ne doit porter de solde reporté (tout commence à zéro)
        $this->assertMatchesRegularExpression('/571.*?0 GNF.*?300 000 GNF/su', $html);
    }
}
