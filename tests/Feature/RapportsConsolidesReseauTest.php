<?php

namespace Tests\Feature;

use App\Models\Boutique;
use App\Models\Plan;
use App\Services\VenteService;
use Tests\TestCase;

/** Rapports comptables/fiscaux (résultat, TVA, écritures, grand livre, balance) consolidés sur tout un réseau de boutiques. */
class RapportsConsolidesReseauTest extends TestCase
{
    /** Deux boutiques du même réseau, chacune avec une vente en espèces de 300 000 GNF. */
    private function reseauAvecVentes(): array
    {
        [$a, $admin] = $this->creerBoutique('Boutique Kaloum');
        $a->update(['plan_id' => Plan::where('nom', 'Commerce')->value('id')]); // jusqu'à 3 boutiques
        $pA = $this->produit($a, [], 20);
        $this->dans($a, fn () => app(VenteService::class)->creer(['lignes' => [['produit_id' => $pA->id, 'quantite' => 1]], 'mode' => 'especes']), $admin);

        $this->actingAs($admin)->post('/mes-boutiques', ['nom' => 'Boutique Madina', 'ville' => 'Conakry'])->assertRedirect('/tableau-de-bord');
        $b = Boutique::where('nom', 'Boutique Madina')->first();
        $pB = $this->produit($b, [], 20);
        $this->dans($b, fn () => app(VenteService::class)->creer(['lignes' => [['produit_id' => $pB->id, 'quantite' => 1]], 'mode' => 'especes']), $admin);
        $this->post("/mes-boutiques/{$a->id}/ouvrir"); // retour sur A : c'est la boutique "courante" pour la suite

        return [$a->fresh(), $b->fresh(), $admin->fresh()];
    }

    public function test_journal_comptable_consolide_sur_le_reseau(): void
    {
        [$a, $b, $admin] = $this->reseauAvecVentes();
        $du = now()->startOfMonth()->toDateString();
        $au = now()->toDateString();

        // Par défaut (portée boutique) : seule la boutique courante (A) apparaît — une vente comptant de 300 000
        // donne 600 000 de débits (écriture de vente + écriture d'encaissement, chacune de 300 000)
        $seul = $this->actingAs($admin)->get("/rapports/comptable/ecran?du={$du}&au={$au}")->assertOk()->getContent();
        $this->assertStringContainsString('300 000 GNF', $seul);
        preg_match('#Total</td>.*?(\d[\d\s ]*) GNF#su', $seul, $m);
        $this->assertSame('600000', preg_replace('/\D/u', '', $m[1]));

        // Portée réseau : les deux boutiques sont cumulées (1 200 000 GNF de débits)
        $reseau = $this->get("/rapports/comptable/ecran?du={$du}&au={$au}&portee=reseau")->assertOk()->getContent();
        $this->assertStringContainsString('Boutique Kaloum', $reseau);
        $this->assertStringContainsString('Boutique Madina', $reseau);
        preg_match('#Total</td>.*?(\d[\d\s ]*) GNF#su', $reseau, $m2);
        $this->assertSame('1200000', preg_replace('/\D/u', '', $m2[1]));

        $this->get("/rapports/comptable/excel?du={$du}&au={$au}&portee=reseau")->assertOk()->assertDownload();
    }

    public function test_resultat_et_tva_consolides(): void
    {
        [$a, $b, $admin] = $this->reseauAvecVentes();
        $du = now()->startOfMonth()->toDateString();
        $au = now()->toDateString();

        $resultat = $this->actingAs($admin)->get("/rapports/resultat/ecran?du={$du}&au={$au}&portee=reseau")->assertOk()->getContent();
        $this->assertStringContainsString('600 000 GNF', $resultat);

        $tva = $this->get("/rapports/tva/ecran?du={$du}&au={$au}&portee=reseau")->assertOk()->getContent();
        $this->assertStringContainsString('600 000 GNF', $tva);
    }

    public function test_boutique_seule_ne_peut_pas_forcer_la_portee_reseau(): void
    {
        [$b, $admin] = $this->creerBoutique();
        $p = $this->produit($b, [], 20);
        $this->dans($b, fn () => app(VenteService::class)->creer(['lignes' => [['produit_id' => $p->id, 'quantite' => 1]], 'mode' => 'especes']), $admin);
        $du = now()->startOfMonth()->toDateString();
        $au = now()->toDateString();

        // Un seul point de vente : le paramètre "reseau" est ignoré, pas d'erreur, juste les données de cette boutique
        $r = $this->actingAs($admin)->get("/rapports/comptable/ecran?du={$du}&au={$au}&portee=reseau")->assertOk()->getContent();
        preg_match('#Total</td>.*?(\d[\d\s ]*) GNF#su', $r, $m);
        $this->assertSame('600000', preg_replace('/\D/u', '', $m[1]));
    }

    public function test_vendeur_ne_voit_pas_le_selecteur_de_portee(): void
    {
        [$a, $b, $admin] = $this->reseauAvecVentes();
        $vendeur = $this->dans($a, fn () => \App\Models\User::create(['boutique_id' => $a->id, 'role_id' => \App\Models\Role::where('nom', 'Vendeur')->first()->id,
            'prenom' => 'V', 'nom' => 'Vendeur', 'email' => 'vendeur@test.gn', 'password' => 'secret123', 'actif' => true]));
        $this->actingAs($vendeur)->get('/rapports')->assertDontSee('Tout le réseau');
    }
}
