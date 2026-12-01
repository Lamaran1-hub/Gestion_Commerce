<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Role;
use App\Models\User;
use App\Services\VenteService;
use Tests\TestCase;

/** Bloc 7 de docs/PROMPT_FINALISATION.md, étape 1 : assistant chiffres, questions préparées. */
class AssistantChiffresTest extends TestCase
{
    /** Voit les rapports (donc l'assistant chiffres), mais pas les prix d'achat ni les marges. */
    private function assistantSansMarges($b): User
    {
        $role = $this->dans($b, fn () => Role::create(['nom' => 'Assistant', 'permissions' => ['rapports.voir', 'ventes.voir']]));

        return User::create(['boutique_id' => $b->id, 'prenom' => 'Fanta', 'nom' => 'Keita', 'email' => 'fanta@test.gn', 'password' => 'secret123',
            'role_id' => $role->id, 'actif' => true]);
    }

    public function test_ca_du_mois_totalise_les_ventes_validees_de_ce_mois(): void
    {
        [$b, $admin] = $this->creerBoutique();
        $p = $this->produit($b, [], 10);
        $this->dans($b, fn () => app(VenteService::class)->creer(['mode' => 'especes', 'montant_recu' => 1_000_000,
            'lignes' => [['produit_id' => $p->id, 'quantite' => 1]]]), $admin);

        $this->actingAs($admin)->get('/assistant-chiffres/ca_du_mois')
            ->assertOk()->assertSee('300 000');
    }

    public function test_le_vendeur_sans_droit_prix_achat_ne_voit_pas_le_benefice(): void
    {
        [$b, $admin] = $this->creerBoutique();
        $p = $this->produit($b, ['prix_achat' => 100_000, 'prix_vente' => 300_000], 10);
        $this->dans($b, fn () => app(VenteService::class)->creer(['mode' => 'especes', 'montant_recu' => 1_000_000,
            'lignes' => [['produit_id' => $p->id, 'quantite' => 1]]]), $admin);
        $assistant = $this->assistantSansMarges($b);

        $this->actingAs($assistant)->get('/assistant-chiffres/benefice_par_categorie')
            ->assertOk()->assertSee("n'avez pas le droit");
        $this->actingAs($assistant)->get('/assistant-chiffres/produit_plus_rentable')
            ->assertOk()->assertSee("n'avez pas le droit");
    }

    public function test_le_gerant_voit_le_produit_le_plus_rentable(): void
    {
        [$b, $admin] = $this->creerBoutique();
        $p = $this->produit($b, ['designation' => 'Riz 25 kg', 'prix_achat' => 100_000, 'prix_vente' => 300_000], 10);
        $this->dans($b, fn () => app(VenteService::class)->creer(['mode' => 'especes', 'montant_recu' => 1_000_000,
            'lignes' => [['produit_id' => $p->id, 'quantite' => 1]]]), $admin);

        $this->actingAs($admin)->get('/assistant-chiffres/produit_plus_rentable')
            ->assertOk()->assertSee('Riz 25 kg');
    }

    public function test_meilleur_vendeur_du_mois(): void
    {
        [$b, $admin] = $this->creerBoutique();
        $p = $this->produit($b, [], 10);
        $this->dans($b, fn () => app(VenteService::class)->creer(['mode' => 'especes', 'montant_recu' => 1_000_000,
            'lignes' => [['produit_id' => $p->id, 'quantite' => 2]]]), $admin);

        $this->actingAs($admin)->get('/assistant-chiffres/meilleur_vendeur')
            ->assertOk()->assertSee($admin->nomComplet());
    }

    public function test_clients_qui_doivent_depuis_plus_de_30_jours(): void
    {
        [$b, $admin] = $this->creerBoutique();
        $ancien = $this->dans($b, fn () => Client::create(['nom' => 'Ancien débiteur']));
        $recent = $this->dans($b, fn () => Client::create(['nom' => 'Récent débiteur']));
        $p = $this->produit($b, [], 10);

        $this->dans($b, function () use ($p, $ancien, $admin) {
            $v = app(VenteService::class)->creer(['client_id' => $ancien->id, 'mode' => 'especes', 'montant_recu' => 0,
                'lignes' => [['produit_id' => $p->id, 'quantite' => 1]]]);
            $v->forceFill(['date_vente' => now()->subDays(35)])->save();
        }, $admin);
        $this->dans($b, fn () => app(VenteService::class)->creer(['client_id' => $recent->id, 'mode' => 'especes', 'montant_recu' => 0,
            'lignes' => [['produit_id' => $p->id, 'quantite' => 1]]]), $admin);

        $reponse = $this->actingAs($admin)->get('/assistant-chiffres/clients_retard_30_jours')->assertOk();
        $reponse->assertSee('Ancien débiteur')->assertDontSee('Récent débiteur');
    }

    public function test_cloisonnement_entre_boutiques(): void
    {
        [$a, $adminA] = $this->creerBoutique('Boutique A', 'a@test.gn');
        [$b, $adminB] = $this->creerBoutique('Boutique B', 'b@test.gn');
        $pA = $this->produit($a, [], 10);
        $this->dans($a, fn () => app(VenteService::class)->creer(['mode' => 'especes', 'montant_recu' => 1_000_000,
            'lignes' => [['produit_id' => $pA->id, 'quantite' => 1]]]), $adminA);

        $this->actingAs($adminB)->get('/assistant-chiffres/ca_du_mois')
            ->assertOk()->assertSee('0 GNF');
    }

    public function test_la_question_libre_est_refusee_sans_cle_api_configuree(): void
    {
        [$b, $admin] = $this->creerBoutique();
        config(['services.anthropic.key' => null]);

        $this->actingAs($admin)->get('/assistant-chiffres')
            ->assertOk()->assertDontSee('Poser une question libre');
        $this->actingAs($admin)->post('/assistant-chiffres/poser', ['question' => 'Combien ai-je vendu ?'])
            ->assertNotFound();
    }
}
