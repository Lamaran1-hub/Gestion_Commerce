<?php

namespace Tests\Feature;

use App\Models\Boutique;
use App\Models\Plan;
use App\Services\VenteService;
use Tests\TestCase;

/** Bloc 3 de docs/PROMPT_FINALISATION.md : tableau de bord « au franc près ». */
class DashboardTest extends TestCase
{
    public function test_ventes_et_benefice_du_jour_restent_aujourdhui_quelle_que_soit_la_periode(): void
    {
        [$b, $admin] = $this->creerBoutique();
        $p = $this->produit($b, ['prix_achat' => 1000, 'prix_vente' => 1500], 10);
        $this->dans($b, fn () => app(VenteService::class)->creer(['lignes' => [['produit_id' => $p->id, 'quantite' => 2]], 'mode' => 'especes']), $admin);

        // « Cette année » est la période affichée, mais « Ventes du jour » / « Bénéfice du jour » restent aujourd'hui
        $reponse = $this->actingAs($admin)->get('/tableau-de-bord?periode=annee');
        $reponse->assertOk()->assertSee('Ventes du jour')->assertSee('Bénéfice du jour')
            ->assertSeeInOrder(['Ventes du jour', '3 000 GNF', 'Bénéfice du jour', '1 000 GNF']);
    }

    public function test_sept_jours_ne_plante_pas_sans_aucune_vente_un_jour_donne(): void
    {
        // Boutique toute neuve : aucune vente sur les 7 derniers jours (régression : undefined array key)
        [$b, $admin] = $this->creerBoutique();
        $this->actingAs($admin)->get('/tableau-de-bord')->assertOk()->assertSee('Ventes des 7 derniers jours');
    }

    public function test_cinq_meilleures_ventes_au_plus(): void
    {
        [$b, $admin] = $this->creerBoutique();
        // Totaux distincts (sinon l'ordre entre égalités n'est pas garanti) : Produit 6 est toujours le plus petit, donc exclu du top 5
        foreach (range(1, 6) as $i) {
            $p = $this->produit($b, ['designation' => "Produit {$i}", 'code_barre' => "P{$i}", 'prix_achat' => 1000, 'prix_vente' => (7 - $i) * 100_000], 10);
            $this->dans($b, fn () => app(VenteService::class)->creer(['lignes' => [['produit_id' => $p->id, 'quantite' => 1]], 'mode' => 'especes']), $admin);
        }

        $reponse = $this->actingAs($admin)->get('/tableau-de-bord?periode=annee');
        $reponse->assertOk();
        foreach (range(1, 5) as $i) {
            $reponse->assertSee("Produit {$i}");
        }
        $reponse->assertDontSee('Produit 6');
    }

    public function test_benefice_masque_sans_le_droit_de_voir_le_prix_dachat(): void
    {
        [$b, $admin] = $this->creerBoutique();
        // Voit le tableau de bord, mais pas les prix d'achat : rôle sur mesure, aucun des 3 rôles par défaut ne correspond
        $role = $this->dans($b, fn () => \App\Models\Role::create(['nom' => 'Chef de rayon', 'permissions' => ['dashboard.voir', 'ventes.voir']]));
        $chef = $this->dans($b, fn () => \App\Models\User::create(['boutique_id' => $b->id, 'prenom' => 'Awa', 'nom' => 'Test',
            'email' => 'awa@test.gn', 'password' => 'secret123', 'actif' => true, 'role_id' => $role->id]));

        $reponse = $this->actingAs($chef)->get('/tableau-de-bord');
        $reponse->assertOk()->assertDontSee('Bénéfice du jour')->assertDontSee('Marge brute');
    }

    public function test_portee_reseau_consolide_les_boutiques_du_reseau(): void
    {
        [$a, $admin] = $this->creerBoutique('Boutique Kaloum');
        $a->update(['plan_id' => Plan::where('nom', 'Commerce')->value('id')]);
        $this->actingAs($admin)->post('/mes-boutiques', ['nom' => 'Boutique Madina', 'ville' => 'Conakry', 'copier_catalogue' => 0])
            ->assertRedirect('/tableau-de-bord');
        $b = Boutique::where('nom', 'Boutique Madina')->first();
        $p = $this->produit($b, ['prix_achat' => 1000, 'prix_vente' => 1500], 10);
        $this->dans($b, fn () => app(VenteService::class)->creer(['lignes' => [['produit_id' => $p->id, 'quantite' => 1]], 'mode' => 'especes']), $admin);

        // Revenu sur la boutique d'origine (vide) : la portée « boutique » ne voit pas la vente de l'autre point de vente
        $this->actingAs($admin)->post("/mes-boutiques/{$a->id}/ouvrir");
        $this->get('/tableau-de-bord?periode=annee')->assertOk()->assertSee('Portée du tableau de bord')
            ->assertSeeInOrder(['Ventes du jour', '0 GNF']);

        // Bascule « tout le réseau » : la vente de Boutique Madina apparaît depuis Boutique Kaloum
        $this->get('/tableau-de-bord?periode=annee&portee=reseau')->assertOk()
            ->assertSeeInOrder(['Ventes du jour', '1 500 GNF']);
    }

    public function test_pas_de_bascule_reseau_pour_une_boutique_seule(): void
    {
        [$b, $admin] = $this->creerBoutique();
        $this->actingAs($admin)->get('/tableau-de-bord')->assertOk()->assertDontSee('Portée du tableau de bord');
    }
}
