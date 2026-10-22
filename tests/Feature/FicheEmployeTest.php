<?php

namespace Tests\Feature;

use App\Models\Pointage;
use App\Models\Role;
use App\Models\User;
use App\Services\AvancesSalaire;
use App\Services\VenteService;
use Carbon\Carbon;
use Tests\TestCase;

/** Fiche employé : objectif et commission du mois, avances sur salaire, pointages ; réservée à qui gère l'équipe. */
class FicheEmployeTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function employe($b): User
    {
        return User::create(['boutique_id' => $b->id, 'role_id' => Role::withoutGlobalScopes()->where(['boutique_id' => $b->id, 'nom' => 'Vendeur'])->value('id'),
            'prenom' => 'Awa', 'nom' => 'Sow', 'email' => 'awa@test.gn', 'password' => 'secret123',
            'objectif_mensuel' => 1_000_000, 'commission_pct' => 2]);
    }

    public function test_la_fiche_montre_ventes_avances_et_pointages_du_mois(): void
    {
        Carbon::setTestNow('2026-09-15 09:00');
        [$b, $admin] = $this->creerBoutique();
        $awa = $this->employe($b);
        $p = $this->produit($b, [], 20);

        $this->dans($b, fn () => app(VenteService::class)->creer(['lignes' => [['produit_id' => $p->id, 'quantite' => 1]], 'mode' => 'especes']), $awa);
        $this->dans($b, fn () => Pointage::create(['user_id' => $awa->id, 'arrivee' => now()->setTime(8, 0), 'depart' => now()->setTime(17, 0)]));
        $this->dans($b, fn () => app(AvancesSalaire::class)->accorder($awa, 50_000, 'especes', 'Avance test', $admin));

        $page = $this->actingAs($admin)->get("/equipe/{$awa->id}")->assertOk()
            ->assertSee('Awa Sow')->assertSee('Vendeur')
            ->assertSee('300 000')     // CA du mois (prix de vente du produit)
            ->assertSee('6 000')       // commission 2 % du CA HT
            ->assertSee('50 000')      // avance en cours
            ->assertSee('9 h 00')      // durée du pointage
            ->assertSee("Aucune commission versée pour l'instant.", false);

        // Lien depuis le tableau de synthèse de l'équipe
        $this->get('/equipe')->assertSee(route('equipe.show', $awa), false);
    }

    public function test_fiche_reservee_a_qui_gere_lequipe_et_isolee_par_boutique(): void
    {
        [$b, $admin] = $this->creerBoutique();
        $awa = $this->employe($b);

        $this->actingAs($awa)->get("/equipe/{$awa->id}")->assertForbidden();

        [$autre, $adminAutre] = $this->creerBoutique('Autre', 'autre@test.gn');
        $this->actingAs($adminAutre)->get("/equipe/{$awa->id}")->assertNotFound();
    }
}
