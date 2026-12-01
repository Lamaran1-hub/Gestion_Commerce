<?php

namespace Tests\Feature;

use App\Models\Client;
use Tests\TestCase;

/** Bloc 5 de docs/PROMPT_FINALISATION.md — écrans par métier, premier métier : Réparation. */
class ReparationTest extends TestCase
{
    private function boutiqueReparation(): array
    {
        [$b, $admin] = $this->creerBoutique();
        $b->update(['secteur' => 'Réparation (téléphones, électronique...)']);

        return [$b->fresh(), $admin];
    }

    public function test_ecran_invisible_hors_secteur_reparation(): void
    {
        [$b, $admin] = $this->creerBoutique('Quincaillerie Test');
        $b->update(['secteur' => 'Quincaillerie']);

        $this->actingAs($admin)->get('/reparations')->assertNotFound();
    }

    public function test_parcours_complet_prise_en_charge_devis_facturation(): void
    {
        [$b, $admin] = $this->boutiqueReparation();
        $client = $this->dans($b, fn () => Client::create(['nom' => 'Diallo', 'telephone' => '620112233']));
        $ecran = $this->produit($b, ['designation' => 'Écran Galaxy A10', 'prix_achat' => 80_000, 'prix_vente' => 120_000], 5);
        $mainOeuvre = $this->produit($b, ['designation' => 'Main d\'œuvre', 'prix_achat' => 0, 'prix_vente' => 50_000, 'achat_actif' => false], 999_999);

        $reponse = $this->actingAs($admin)->post('/reparations', [
            'client_id' => $client->id, 'appareil' => 'Smartphone Samsung Galaxy A10', 'numero_serie' => 'IMEI123456',
            'panne' => "L'écran est cassé.", 'garantie_jours' => 30,
        ]);
        $reponse->assertRedirect();
        $r = \App\Models\Reparation::firstOrFail();
        $this->assertSame('recu', $r->statut);
        $this->assertSame('Diallo', $r->nomClient());

        // Diagnostic : le devis est établi (pièce + main d'œuvre)
        $this->actingAs($admin)->post("/reparations/{$r->id}/devis", [
            'lignes' => [
                ['produit_id' => $ecran->id, 'quantite' => 1],
                ['produit_id' => $mainOeuvre->id, 'quantite' => 1, 'prix_unitaire' => '75 000'],
            ],
        ])->assertRedirect();
        $r = $r->fresh();
        $this->assertSame('diagnostic', $r->statut);
        $this->assertNotNull($r->devis_id);
        $this->assertSame(120_000 + 75_000, $r->devis->total_ttc);
        // Le stock ne bouge pas tant que ce n'est qu'un devis
        $this->assertSame(5.0, $ecran->fresh()->stock);

        $this->actingAs($admin)->post("/reparations/{$r->id}/statut", ['statut' => 'en_reparation'])->assertRedirect();
        $this->actingAs($admin)->post("/reparations/{$r->id}/statut", ['statut' => 'pret'])->assertRedirect();
        $r = $r->fresh();
        $this->assertSame('pret', $r->statut);
        $this->assertNotNull($r->pret_le);

        // Livraison : facturation, le stock sort enfin
        $this->actingAs($admin)->post("/reparations/{$r->id}/facturer", ['mode' => 'especes'])->assertRedirect();
        $r = $r->fresh();
        $this->assertSame('livre', $r->statut);
        $this->assertNotNull($r->livre_le);
        $this->assertSame(4.0, $ecran->fresh()->stock);
        $this->assertNotNull($r->devis->fresh()->vente);
        $this->assertSame($r->livre_le->addDays(30)->toDateString(), $r->garantieJusquau()->toDateString());
    }

    public function test_impossible_de_facturer_sans_devis(): void
    {
        [$b, $admin] = $this->boutiqueReparation();
        $r = $this->dans($b, fn () => \App\Models\Reparation::create(['numero' => 'REP-1', 'appareil' => 'Tablette', 'panne' => 'Ne charge plus', 'user_id' => $admin->id]));

        $this->actingAs($admin)->post("/reparations/{$r->id}/facturer", ['mode' => 'especes'])->assertSessionHas('erreur');
    }

    public function test_transition_de_statut_invalide_refusee(): void
    {
        [$b, $admin] = $this->boutiqueReparation();
        $r = $this->dans($b, fn () => \App\Models\Reparation::create(['numero' => 'REP-1', 'appareil' => 'Tablette', 'panne' => 'Ne charge plus', 'user_id' => $admin->id]));

        // « reçu » ne peut pas passer directement à « pret »
        $this->actingAs($admin)->post("/reparations/{$r->id}/statut", ['statut' => 'pret'])->assertSessionHas('erreur');
        $this->assertSame('recu', $r->fresh()->statut);
    }

    public function test_annulation_rembourse_acompte(): void
    {
        [$b, $admin] = $this->boutiqueReparation();
        $p = $this->produit($b, ['designation' => 'Batterie', 'prix_achat' => 20_000, 'prix_vente' => 40_000], 5);
        $client = $this->dans($b, fn () => Client::create(['nom' => 'Camara', 'telephone' => '620998877']));
        $r = $this->dans($b, fn () => \App\Models\Reparation::create(['numero' => 'REP-1', 'client_id' => $client->id, 'appareil' => 'Téléphone', 'panne' => 'Batterie HS', 'user_id' => $admin->id]));

        $this->actingAs($admin)->post("/reparations/{$r->id}/devis", ['lignes' => [['produit_id' => $p->id, 'quantite' => 1]]])->assertRedirect();
        $r = $r->fresh();
        $this->actingAs($admin)->post("/devis/{$r->devis_id}/acomptes", ['montant' => '10 000', 'mode' => 'especes'])->assertRedirect();
        $this->assertSame(10_000, $r->devis->fresh()->acompte);

        $this->actingAs($admin)->post("/reparations/{$r->id}/statut", ['statut' => 'annule'])->assertRedirect();
        $r = $r->fresh();
        $this->assertSame('annule', $r->statut);
        $this->assertSame('annule', $r->devis->fresh()->statut);
    }

    public function test_ticket_imprimable_accessible(): void
    {
        [$b, $admin] = $this->boutiqueReparation();
        $r = $this->dans($b, fn () => \App\Models\Reparation::create(['numero' => 'REP-1', 'appareil' => 'Console de jeu', 'panne' => 'Ne s\'allume plus', 'user_id' => $admin->id]));

        $this->actingAs($admin)->get("/reparations/{$r->id}/ticket")->assertOk()->assertSee('REP-1')->assertSee('Console de jeu');
    }
}
