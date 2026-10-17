<?php

namespace Tests\Feature;

use App\Models\Devis;
use App\Models\Vente;
use App\Services\MisesDeCote;
use Tests\TestCase;

/** Mise de côté : la marchandise d'un devis avec acompte est réservée au client jusqu'à la date limite. */
class MiseDeCoteTest extends TestCase
{
    public function test_marchandise_reservee_jusqu_au_retrait_du_client(): void
    {
        [$b, $admin] = $this->creerBoutique();
        $pagne = $this->produit($b, ['designation' => 'Pagne wax', 'prix_achat' => 100_000, 'prix_vente' => 150_000], 5);
        $this->actingAs($admin)->post('/caisse/fond', ['montant' => '100 000']);
        $this->post('/devis', ['client_nom' => 'Mariama Bah', 'lignes' => [['produit_id' => $pagne->id, 'quantite' => 3]]]);
        $d = $this->dans($b, fn () => Devis::sole());
        $limite = today()->addDays(20)->toDateString();

        // Pas de mise de côté sans acompte
        $this->post("/devis/{$d->id}/mise-de-cote", ['jusquau' => $limite])->assertSessionHas('erreur', fn ($m) => str_contains($m, 'acompte'));
        $this->post("/devis/{$d->id}/acomptes", ['montant' => '100 000', 'mode' => 'especes'])->assertSessionHas('succes');
        $this->post("/devis/{$d->id}/mise-de-cote", ['jusquau' => $limite])->assertSessionHas('succes');
        $d->refresh();
        $this->assertTrue($d->estMisDeCote());
        $this->assertSame($limite, $d->valable_jusqu_au->toDateString());
        $this->assertSame([$pagne->id => 3.0], $this->dans($b, fn () => app(MisesDeCote::class)->reserves()));

        // La caisse ne vend que ce qui n'est pas réservé : 2 sur 5
        $this->post('/ventes', ['lignes' => [['produit_id' => $pagne->id, 'quantite' => 3]], 'mode' => 'especes'])
            ->assertSessionHas('erreur', fn ($m) => str_contains($m, 'dont 3 mis de côté') && str_contains($m, 'Mariama Bah') && str_contains($m, 'Vous pouvez en vendre 2'));
        $this->post('/ventes', ['lignes' => [['produit_id' => $pagne->id, 'quantite' => 2]], 'mode' => 'especes'])->assertSessionHas('succes');
        $this->assertEquals(3, $pagne->fresh()->stock);

        // Une autre mise de côté ne peut pas prendre la même marchandise
        $this->post('/devis', ['client_nom' => 'Binta', 'lignes' => [['produit_id' => $pagne->id, 'quantite' => 1]]]);
        $autre = $this->dans($b, fn () => Devis::latest('id')->first());
        $this->post("/devis/{$autre->id}/acomptes", ['montant' => '50 000', 'mode' => 'especes']);
        $this->post("/devis/{$autre->id}/mise-de-cote", ['jusquau' => $limite])->assertSessionHas('erreur', fn ($m) => str_contains($m, 'Pas assez de « Pagne wax »'));

        // Écrans : fiche produit, liste des devis, devis, caisse
        $this->get("/produits/{$pagne->id}")->assertSee('dont 3 mis de côté')->assertSee('0 à vendre');
        $this->get('/devis?etat=mis_de_cote')->assertSee($d->numero)->assertDontSee($autre->numero)->assertSee('Mis de côté (1)');
        $this->get("/devis/{$d->id}")->assertSee('Marchandise mise de côté')->assertSee('22 % payé');
        $this->get('/caisse')->assertOk()->assertSee('"reserve":3', false);

        // Le client solde et emporte sa marchandise : sa propre réservation lui revient
        $this->post("/devis/{$d->id}/vente", ['mode' => 'especes'])->assertSessionHas('succes');
        $this->assertEquals(0, $pagne->fresh()->stock);
        $this->assertSame([], $this->dans($b, fn () => app(MisesDeCote::class)->reserves()));
        $this->assertSame('converti', $d->fresh()->statut);
    }

    public function test_reservation_levee_ou_depassee_rend_la_marchandise_vendable(): void
    {
        [$b, $admin] = $this->creerBoutique();
        $p = $this->produit($b, ['designation' => 'Ventilateur', 'prix_achat' => 200_000, 'prix_vente' => 300_000], 1);
        $this->actingAs($admin)->post('/caisse/fond', ['montant' => '100 000']);
        $this->post('/devis', ['client_nom' => 'Ibrahima', 'lignes' => [['produit_id' => $p->id, 'quantite' => 1]]]);
        $d = $this->dans($b, fn () => Devis::sole());
        $this->post("/devis/{$d->id}/acomptes", ['montant' => '50 000', 'mode' => 'especes']);
        $this->post("/devis/{$d->id}/mise-de-cote", ['jusquau' => today()->addDays(200)->toDateString()])->assertSessionHas('erreur', fn ($m) => str_contains($m, '90 jours'));
        $this->post("/devis/{$d->id}/mise-de-cote", ['jusquau' => today()->addDays(3)->toDateString()])->assertSessionHas('succes');
        $this->post('/ventes', ['lignes' => [['produit_id' => $p->id, 'quantite' => 1]], 'mode' => 'especes'])->assertSessionHas('erreur');

        // Levée par le commerçant : de nouveau vendable, le devis reste en cours avec son acompte
        $this->delete("/devis/{$d->id}/mise-de-cote")->assertSessionHas('succes');
        $this->assertFalse($d->fresh()->estMisDeCote());
        $this->assertSame([50_000, 'en_cours'], [$d->fresh()->acompte, $d->fresh()->statut]);

        // Date limite dépassée : la réservation tombe d'elle-même
        $this->post("/devis/{$d->id}/mise-de-cote", ['jusquau' => today()->addDays(3)->toDateString()])->assertSessionHas('succes');
        $this->travel(5)->days();
        $this->flushSession(); // déconnexion après inactivité : on se reconnecte
        $this->actingAs($admin)->post('/caisse/fond', ['montant' => '100 000']);
        $this->post('/ventes', ['lignes' => [['produit_id' => $p->id, 'quantite' => 1]], 'mode' => 'especes'])->assertSessionHas('succes');
        $this->assertSame(1, $this->dans($b, fn () => Vente::count()));
    }
}
