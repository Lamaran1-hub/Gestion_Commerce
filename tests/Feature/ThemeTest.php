<?php

namespace Tests\Feature;

use Tests\TestCase;

/** Thème clair/sombre : préférence personnelle de l'utilisateur (voir DESIGN.md § Thème sombre). */
class ThemeTest extends TestCase
{
    public function test_clair_par_defaut(): void
    {
        [, $admin] = $this->creerBoutique();

        $this->actingAs($admin)->get('/tableau-de-bord')
            ->assertOk()->assertSee('data-theme="clair"', false)->assertSee('data-bs-theme="light"', false);
    }

    public function test_basculer_vers_sombre_et_le_retenir(): void
    {
        [, $admin] = $this->creerBoutique();

        $this->actingAs($admin)->post('/profil/theme', ['theme' => 'sombre'])->assertRedirect();
        $this->assertSame('sombre', $admin->fresh()->preference('apparence', [])['theme']);

        // Mémorisé : une autre page affiche tout de suite le thème sombre (pas de flash de l'ancien thème)
        $this->actingAs($admin)->get('/tableau-de-bord')
            ->assertOk()->assertSee('data-theme="sombre"', false)->assertSee('data-bs-theme="dark"', false);
    }

    public function test_valeur_invalide_refusee(): void
    {
        [, $admin] = $this->creerBoutique();

        $this->actingAs($admin)->post('/profil/theme', ['theme' => 'bleu'])->assertSessionHasErrors('theme');
        $this->assertNull($admin->fresh()->preference('apparence'));
    }

    public function test_reste_une_preference_personnelle_pas_partagee_par_la_boutique(): void
    {
        [$b, $admin] = $this->creerBoutique();
        $vendeur = $this->dans($b, fn () => \App\Models\User::create(['boutique_id' => $b->id,
            'role_id' => \App\Models\Role::withoutGlobalScopes()->where(['boutique_id' => $b->id, 'nom' => 'Vendeur'])->value('id'),
            'prenom' => 'Awa', 'nom' => 'Vendeuse', 'email' => 'awa@test.gn', 'password' => 'secret123']));

        $this->actingAs($admin)->post('/profil/theme', ['theme' => 'sombre']);

        $this->actingAs($vendeur)->get('/profil')->assertOk()->assertSee('data-theme="clair"', false);
    }
}
