<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Emballage;
use App\Models\MouvementEmballage;
use App\Models\Vente;
use App\Services\CaisseService;
use App\Services\Consignes;
use Tests\TestCase;

/** Emballages consignés : réglés sur la vente (échange, consigne, prêt), vides rapportés, gardés, vente annulée. */
class ConsignesTest extends TestCase
{
    private function boutique(): array
    {
        [$b, $admin] = $this->creerBoutique();
        $this->actingAs($admin)->post('/emballages', ['nom' => 'Casier 24', 'consigne' => '20 000'])->assertSessionHas('succes');
        $e = $this->dans($b, fn () => Emballage::sole());
        $p = $this->produit($b, ['designation' => 'Casier de bière', 'unite' => 'casier', 'prix_achat' => 100_000, 'prix_vente' => 120_000, 'emballage_id' => $e->id], 20);
        $client = $this->dans($b, fn () => Client::create(['nom' => 'Diallo', 'prenom' => 'Kadiatou', 'telephone' => '622000111']));
        $this->post('/caisse/fond', ['montant' => '0']);

        return [$b, $admin, $e, $p, $client];
    }

    private function vendre($p, int $qte, ?Client $client = null): Vente
    {
        $this->post('/ventes', ['lignes' => [['produit_id' => $p->id, 'quantite' => $qte]], 'mode' => 'especes', 'client_id' => $client?->id])->assertRedirect();

        return Vente::withoutGlobalScopes()->latest('id')->first();
    }

    public function test_reglement_sur_la_vente_puis_retour_des_vides(): void
    {
        [$b, $admin, $e, $p, $client] = $this->boutique();
        $this->get('/produits/'.$p->id.'/modifier')->assertSee('Casier 24 — consigne 20 000 GNF');
        $v = $this->vendre($p, 3, $client);
        $this->get("/ventes/{$v->id}")->assertSee('Emballages consignés')->assertSee('3 à régler')->assertSee('Prêt (le client les doit)');

        $this->post("/ventes/{$v->id}/consignes", ['emballage_id' => $e->id, 'quantite' => 1, 'choix' => 'echange'])->assertSessionHas('succes');
        $this->post("/ventes/{$v->id}/consignes", ['emballage_id' => $e->id, 'quantite' => 1, 'choix' => 'consigne', 'mode' => 'especes'])
            ->assertSessionHas('succes', fn ($m) => str_contains($m, '20 000 GNF encaissés'));
        $this->post("/ventes/{$v->id}/consignes", ['emballage_id' => $e->id, 'quantite' => 2, 'choix' => 'pret'])
            ->assertSessionHas('erreur', fn ($m) => str_contains($m, 'Il reste 1 Casier 24'));
        $this->post("/ventes/{$v->id}/consignes", ['emballage_id' => $e->id, 'quantite' => 1, 'choix' => 'pret'])->assertSessionHas('succes');
        $this->get("/ventes/{$v->id}")->assertDontSee('à régler')->assertSee('Prêté (consigne non payée)');

        // La consigne entre dans la caisse sans être une vente
        $bilan = $this->dans($b, fn () => app(CaisseService::class)->bilan($admin, now()));
        $this->assertSame(360_000 + 20_000, $bilan['net']['especes']);
        $this->assertSame(360_000, $bilan['total_ventes']);

        $this->get("/clients/{$client->id}")->assertSee('Emballages à rendre')->assertSee('2 Casier 24')->assertSee('dont 1 prêté(s)');
        $this->get('/consignes')->assertOk()->assertSee('Kadiatou')->assertSee('20 000 GNF');

        // Trop de vides : refusé ; puis 2 vides : le prêté d'abord (rien), le consigné ensuite (20 000 rendus)
        $this->post('/consignes/retour', ['client_id' => $client->id, 'emballage_id' => $e->id, 'quantite' => 3])
            ->assertSessionHas('erreur', fn ($m) => str_contains($m, "n'a que 2 Casier 24"));
        $this->post('/consignes/retour', ['client_id' => $client->id, 'emballage_id' => $e->id, 'quantite' => 1])
            ->assertSessionHas('succes', fn ($m) => str_contains($m, 'rien à rendre'));
        $this->post('/consignes/retour', ['client_id' => $client->id, 'emballage_id' => $e->id, 'quantite' => 1, 'mode' => 'especes'])
            ->assertSessionHas('succes', fn ($m) => str_contains($m, 'rendez 20 000 GNF'));
        $this->assertSame(['chez_client' => 0, 'consignes' => 0, 'pretes' => 0, 'depot' => 0], $this->dans($b, fn () => app(Consignes::class)->solde($client, $e)));

        // Client de passage qui rapporte un vide : la consigne en cours lui est rendue
        $this->post('/consignes/retour', ['emballage_id' => $e->id, 'quantite' => 1])->assertSessionHas('succes', fn ($m) => str_contains($m, 'rendez 20 000 GNF'));
        $bilan = $this->dans($b, fn () => app(CaisseService::class)->bilan($admin, now()));
        $this->assertSame(360_000 + 20_000 - 40_000, $bilan['net']['especes']);
        $this->assertSame(40_000, $bilan['rembourse']['especes']);
    }

    public function test_pret_garde_et_annulation(): void
    {
        [$b, $admin, $e, $p, $client] = $this->boutique();

        // Client de passage : pas de prêt possible
        $v = $this->vendre($p, 1);
        $this->get("/ventes/{$v->id}")->assertDontSee('Prêt (le client les doit)');
        $this->post("/ventes/{$v->id}/consignes", ['emballage_id' => $e->id, 'quantite' => 1, 'choix' => 'pret'])
            ->assertSessionHas('erreur', fn ($m) => str_contains($m, 'client enregistré'));

        // Prêt de 2 casiers, 1 cassé : le client paie la consigne de l'emballage prêté
        $v2 = $this->vendre($p, 2, $client);
        $this->post("/ventes/{$v2->id}/consignes", ['emballage_id' => $e->id, 'quantite' => 2, 'choix' => 'pret']);
        $this->post('/consignes/garde', ['client_id' => $client->id, 'emballage_id' => $e->id, 'quantite' => 1, 'mode' => 'orange_money'])
            ->assertSessionHas('succes', fn ($m) => str_contains($m, '20 000 GNF encaissés'));
        $this->assertSame(1, $this->dans($b, fn () => app(Consignes::class)->solde($client, $e))['chez_client']);

        // Vente annulée : la consigne payée est rendue, les emballages reviennent
        $v3 = $this->vendre($p, 2, $client);
        $this->post("/ventes/{$v3->id}/consignes", ['emballage_id' => $e->id, 'quantite' => 2, 'choix' => 'consigne', 'mode' => 'especes']);
        $this->assertSame(40_000, $this->dans($b, fn () => app(Consignes::class)->solde($client, $e))['depot']);
        $this->post("/ventes/{$v3->id}/annuler", ['motif' => 'Erreur de saisie'])->assertSessionHas('succes');
        $s = $this->dans($b, fn () => app(Consignes::class)->solde($client, $e));
        $this->assertSame([1, 0], [$s['chez_client'], $s['depot']]);
        $this->assertSame(-40_000, $this->dans($b, fn () => (int) MouvementEmballage::where('type', 'annulation')->sum('montant')));
        $this->get("/ventes/{$v3->id}")->assertDontSee('à régler');

        // Autre boutique : ni ses emballages ni ses ventes
        [$b2, $admin2] = $this->creerBoutique('Autre', 'autre@test.gn');
        $this->flushSession();
        $this->actingAs($admin2)->post("/ventes/{$v2->id}/consignes", ['emballage_id' => $e->id, 'quantite' => 1, 'choix' => 'echange'])->assertNotFound();
        $this->get('/consignes')->assertOk()->assertDontSee('Kadiatou');
    }
}
