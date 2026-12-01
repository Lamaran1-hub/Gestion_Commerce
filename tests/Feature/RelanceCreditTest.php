<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Services\VenteService;
use Tests\TestCase;

/** Bloc 4 de docs/PROMPT_FINALISATION.md : crédits, relance en un geste. */
class RelanceCreditTest extends TestCase
{
    public function test_message_de_relance_personnalise_avec_les_variables(): void
    {
        [$b, $admin] = $this->creerBoutique('Quincaillerie Test');
        $b->update(['message_relance' => "Salut {client}, tu dois {montant} a {boutique} depuis {jours} jours."]);
        $client = $this->dans($b, fn () => Client::create(['nom' => 'Diallo', 'telephone' => '620112233']));
        $p = $this->produit($b, [], 10);
        $this->dans($b, fn () => app(VenteService::class)->creer(['client_id' => $client->id, 'mode' => 'especes', 'montant_recu' => 0,
            'lignes' => [['produit_id' => $p->id, 'quantite' => 1]]]), $admin);

        $lien = urldecode($this->actingAs($admin)->post("/clients/{$client->id}/relancer")->headers->get('Location'));
        $this->assertStringContainsString('Salut Diallo, tu dois 300 000 GNF a Quincaillerie Test depuis 0 jours.', $lien);
    }

    public function test_relance_par_sms(): void
    {
        [$b, $admin] = $this->creerBoutique();
        $client = $this->dans($b, fn () => Client::create(['nom' => 'Camara', 'telephone' => '620112233']));
        $p = $this->produit($b, [], 10);
        $this->dans($b, fn () => app(VenteService::class)->creer(['client_id' => $client->id, 'mode' => 'especes', 'montant_recu' => 0,
            'lignes' => [['produit_id' => $p->id, 'quantite' => 1]]]), $admin);

        $r = $this->actingAs($admin)->post("/clients/{$client->id}/relancer-sms");
        $r->assertRedirect();
        $lien = $r->headers->get('Location');
        $this->assertStringStartsWith('sms:+224620112233', $lien);
        $this->assertStringContainsString('Camara', urldecode($lien));
        $this->assertNotNull($client->fresh()->derniere_relance_le);
    }

    public function test_sans_numero_de_telephone_relance_refusee(): void
    {
        [$b, $admin] = $this->creerBoutique();
        $client = $this->dans($b, fn () => Client::create(['nom' => 'Sans Tel']));
        $p = $this->produit($b, [], 10);
        $this->dans($b, fn () => app(VenteService::class)->creer(['client_id' => $client->id, 'mode' => 'especes', 'montant_recu' => 0,
            'lignes' => [['produit_id' => $p->id, 'quantite' => 1]]]), $admin);

        $this->actingAs($admin)->post("/clients/{$client->id}/relancer")->assertSessionHas('erreur');
        $this->actingAs($admin)->post("/clients/{$client->id}/relancer-sms")->assertSessionHas('erreur');
    }

    public function test_liste_des_debiteurs_triee_par_montant_dabord(): void
    {
        [$b, $admin] = $this->creerBoutique();
        $gros = $this->dans($b, fn () => Client::create(['nom' => 'Gros débiteur']));
        $petit = $this->dans($b, fn () => Client::create(['nom' => 'Petit débiteur']));
        $p = $this->produit($b, ['prix_vente' => 500_000], 10);
        $petitProduit = $this->produit($b, ['designation' => 'Petit article', 'prix_achat' => 1000, 'prix_vente' => 50_000], 10);

        $this->dans($b, fn () => app(VenteService::class)->creer(['client_id' => $petit->id, 'mode' => 'especes', 'montant_recu' => 0,
            'lignes' => [['produit_id' => $petitProduit->id, 'quantite' => 1]]]), $admin);
        $this->dans($b, fn () => app(VenteService::class)->creer(['client_id' => $gros->id, 'mode' => 'especes', 'montant_recu' => 0,
            'lignes' => [['produit_id' => $p->id, 'quantite' => 1]]]), $admin);

        $reponse = $this->actingAs($admin)->get('/credits');
        $reponse->assertOk()->assertSeeInOrder(['Gros débiteur', 'Petit débiteur']);
    }

    public function test_a_montant_egal_le_plus_ancien_debiteur_passe_dabord(): void
    {
        [$b, $admin] = $this->creerBoutique();
        $ancien = $this->dans($b, fn () => Client::create(['nom' => 'Ancien débiteur']));
        $recent = $this->dans($b, fn () => Client::create(['nom' => 'Récent débiteur']));
        $p = $this->produit($b, ['prix_vente' => 300_000], 10);

        $this->dans($b, function () use ($p, $ancien, $admin) {
            $v = app(VenteService::class)->creer(['client_id' => $ancien->id, 'mode' => 'especes', 'montant_recu' => 0, 'lignes' => [['produit_id' => $p->id, 'quantite' => 1]]]);
            $v->forceFill(['date_vente' => now()->subDays(30)])->save();
        }, $admin);
        $this->dans($b, fn () => app(VenteService::class)->creer(['client_id' => $recent->id, 'mode' => 'especes', 'montant_recu' => 0, 'lignes' => [['produit_id' => $p->id, 'quantite' => 1]]]), $admin);

        $reponse = $this->actingAs($admin)->get('/credits');
        $reponse->assertOk()->assertSeeInOrder(['Ancien débiteur', 'Récent débiteur']);
    }

    public function test_jours_d_anciennete_affiches(): void
    {
        [$b, $admin] = $this->creerBoutique();
        $client = $this->dans($b, fn () => Client::create(['nom' => 'Ancien']));
        $p = $this->produit($b, [], 10);
        $this->dans($b, function () use ($p, $client, $admin) {
            $v = app(VenteService::class)->creer(['client_id' => $client->id, 'mode' => 'especes', 'montant_recu' => 0,
                'lignes' => [['produit_id' => $p->id, 'quantite' => 1]]]);
            $v->forceFill(['date_vente' => now()->subDays(12)])->save();
        }, $admin);

        $this->actingAs($admin)->get('/credits')->assertOk()->assertSee('(12 j)');
    }
}
