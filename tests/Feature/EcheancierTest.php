<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\EcheanceVente;
use App\Models\Vente;
use App\Services\Echeanciers;
use Tests\TestCase;

/** Vente à tempérament : reste à payer en tranches datées, imputées dans l'ordre ; l'échéance suit la tranche en cours. */
class EcheancierTest extends TestCase
{
    private function credit(?Client $client, string $recu, $b, $admin): Vente
    {
        $p = $this->produit($b, [], 20);   // 300 000
        $this->actingAs($admin)->post('/ventes', ['client_id' => $client?->id, 'lignes' => [['produit_id' => $p->id, 'quantite' => 1]],
            'mode' => 'especes', 'montant_recu' => $recu])->assertRedirect();

        return $this->dans($b, fn () => Vente::latest('id')->first());
    }

    public function test_tranches_payees_dans_l_ordre_report_et_relance(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 2)->setTime(9, 0));
        [$b, $admin] = $this->creerBoutique();
        $b->update(['abonnement_expire_le' => now()->addYears(2)]);
        $client = $this->dans($b, fn () => Client::create(['nom' => 'Camara', 'prenom' => 'Sekou', 'telephone' => '620112233']));
        $v = $this->credit($client, '60 000', $b, $admin);   // reste 240 000

        $this->get("/ventes/{$v->id}")->assertSee('Payer en plusieurs tranches');
        $this->post("/ventes/{$v->id}/echeancier", ['tranches' => 3, 'periode' => 'mois', 'premiere' => '2026-12-05'])
            ->assertSessionHas('succes', fn ($m) => str_contains($m, '3 tranches, la première de 80 000 GNF avant le 05/12/2026'));
        $this->assertSame(['2026-12-05', '2027-01-05', '2027-02-05'], $this->dans($b, fn () => EcheanceVente::orderBy('rang')->get()->map(fn ($e) => $e->date->toDateString())->all()));
        $this->assertSame('2026-12-05', $v->fresh()->echeance->toDateString());
        $this->get("/ventes/{$v->id}")->assertSee('Échéancier (3 tranches)')->assertSee('Tranche 1 avant le')->assertSee('value="80 000"', false);
        $this->get("/ventes/{$v->id}/recu")->assertSee('Tranche 3 · 05/02/2027');

        // 100 000 versés : tranche 1 payée, il reste 60 000 sur la tranche 2, qui devient l'échéance
        $this->post("/ventes/{$v->id}/paiements", ['montant' => '100 000', 'mode' => 'especes'])->assertSessionHas('succes');
        $t = $this->dans($b, fn () => app(Echeanciers::class)->tranches($v->fresh()));
        $this->assertSame(['payee', 'entamee', 'a_venir'], $t->pluck('etat')->all());
        $this->assertSame(60_000, $t[1]['reste']);
        $this->assertSame('2027-01-05', $v->fresh()->echeance->toDateString());
        $this->get("/ventes/{$v->id}")->assertSee('reste 60 000 GNF')->assertSee('value="60 000"', false);

        // Report : pas au-delà de la tranche suivante ; sinon la tranche en cours change de date
        $this->post("/ventes/{$v->id}/echeance", ['echeance' => '2027-02-10'])->assertSessionHas('erreur', fn ($m) => str_contains($m, 'ne peut pas passer après la suivante'));
        $this->post("/ventes/{$v->id}/echeance", ['echeance' => '2027-01-20'])->assertSessionHas('succes');
        $this->assertSame('2027-01-20', $this->dans($b, fn () => EcheanceVente::where('rang', 2)->value('date'))->toDateString());

        // Tranche dépassée : crédit en retard, la relance parle de la tranche
        $this->travelTo(now()->setDate(2027, 1, 25));
        $this->flushSession();
        $this->actingAs($admin->fresh());
        $this->assertTrue($v->fresh()->creditEnRetard());
        $lien = urldecode($this->post("/clients/{$client->id}/relancer")->headers->get('Location'));
        $this->assertStringContainsString('Tranche en retard : 60 000 GNF (tranche 2 sur 3)', $lien);

        // Tout payé : plus rien à payer, tranches payées
        $this->post("/ventes/{$v->id}/paiements", ['montant' => '140 000', 'mode' => 'especes']);
        $this->assertSame(['payee', 'payee', 'payee'], $this->dans($b, fn () => app(Echeanciers::class)->tranches($v->fresh())->pluck('etat')->all()));
        $this->assertFalse($v->fresh()->creditEnRetard());
    }

    public function test_refus_arrondi_et_suppression(): void
    {
        [$b, $admin] = $this->creerBoutique();
        $client = $this->dans($b, fn () => Client::create(['nom' => 'Bah', 'telephone' => '620000002']));

        // Client de passage : refusé
        $comptoir = $this->credit(null, '300 000', $b, $admin);
        $this->post("/ventes/{$comptoir->id}/echeancier", ['tranches' => 3, 'periode' => 'mois', 'premiere' => now()->addMonth()->toDateString()])
            ->assertSessionHas('erreur', fn ($m) => str_contains($m, 'entièrement payée'));

        // 200 000 en 3 tranches toutes les deux semaines : 66 500, 66 500, 67 000
        $v = $this->credit($client, '100 000', $b, $admin);
        $this->post("/ventes/{$v->id}/echeancier", ['tranches' => 1, 'periode' => 'mois', 'premiere' => now()->toDateString()])->assertSessionHasErrors('tranches');
        $this->post("/ventes/{$v->id}/echeancier", ['tranches' => 3, 'periode' => 'quinzaine', 'premiere' => now()->subDay()->toDateString()])
            ->assertSessionHas('erreur', fn ($m) => str_contains($m, 'entre aujourd\'hui et dans un an'));
        $this->post("/ventes/{$v->id}/echeancier", ['tranches' => 3, 'periode' => 'quinzaine', 'premiere' => now()->toDateString()])->assertSessionHas('succes');
        $lignes = $this->dans($b, fn () => EcheanceVente::where('vente_id', $v->id)->orderBy('rang')->get());
        $this->assertSame([66_500, 66_500, 67_000], $lignes->pluck('montant')->all());
        $this->assertSame(now()->addWeeks(4)->toDateString(), $lignes[2]->date->toDateString());

        // Autre boutique : interdit
        [$b2, $admin2] = $this->creerBoutique('Autre', 'autre@test.gn');
        $this->flushSession();
        $this->actingAs($admin2)->delete("/ventes/{$v->id}/echeancier")->assertNotFound();

        // Suppression : une seule date de paiement
        $this->flushSession();
        $this->actingAs($admin)->delete("/ventes/{$v->id}/echeancier")->assertSessionHas('succes');
        $this->assertSame(0, $this->dans($b, fn () => EcheanceVente::count()));
        $this->get("/ventes/{$v->id}")->assertDontSee('Échéancier (');
    }
}
