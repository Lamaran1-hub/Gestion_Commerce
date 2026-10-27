<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Models\User;
use App\Support\Plateforme;
use Tests\TestCase;

/** Pages légales publiques (mentions, conditions, confidentialité) : accessibles sans connexion, liées depuis les pages publiques. */
class PagesLegalesTest extends TestCase
{
    public function test_les_trois_pages_sont_accessibles_sans_connexion(): void
    {
        $this->get('/mentions-legales')->assertOk()->assertSee('Mentions légales');
        $this->get('/conditions-utilisation')->assertOk()->assertSee("Conditions d'utilisation");
        $this->get('/confidentialite')->assertOk()->assertSee('Politique de confidentialité');
    }

    public function test_les_conditions_affichent_les_formules_reellement_en_vente(): void
    {
        $plan = Plan::where('actif', true)->orderBy('prix_mensuel')->first();
        $this->get('/conditions-utilisation')->assertOk()
            ->assertSee($plan->nom)->assertSee(gnf($plan->prix_mensuel));
    }

    public function test_les_mentions_legales_reprennent_les_coordonnees_de_l_editeur(): void
    {
        Plateforme::enregistrer(['societe' => 'Ma Société Test', 'rccm' => 'GC-KIN-2026-A-1234', 'nif' => '123456789']);
        $this->get('/mentions-legales')->assertOk()
            ->assertSee('Ma Société Test')->assertSee('GC-KIN-2026-A-1234')->assertSee('123456789');
    }

    public function test_les_pages_publiques_renvoient_vers_les_pages_legales(): void
    {
        $this->get('/')->assertSee(route('legal.mentions'), false);
        $this->get('/connexion')->assertSee(route('legal.conditions'), false);
        $this->get('/creer-ma-boutique')->assertSee(route('legal.confidentialite'), false);
    }

    public function test_le_proprietaire_peut_enregistrer_rccm_et_nif(): void
    {
        $moi = User::create(['prenom' => 'A', 'nom' => 'B', 'email' => 'x@y.gn', 'password' => 'secret123', 'est_super_admin' => true]);
        $this->actingAs($moi)->put('/admin/parametres', [
            'nom_logiciel' => 'Mon Logiciel', 'societe' => 'Ma Société', 'rccm' => 'GC-KIN-2026-B-5678', 'nif' => '987654321',
        ])->assertRedirect();
        $this->assertSame('GC-KIN-2026-B-5678', Plateforme::get('rccm'));
        $this->assertSame('987654321', Plateforme::get('nif'));
    }
}
