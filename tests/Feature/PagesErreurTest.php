<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Tests\TestCase;

/** Pages d'erreur (404, 403, 500, 503, 429, 419) : stylées comme le reste du site, jamais la page par défaut de Laravel. */
class PagesErreurTest extends TestCase
{
    public function test_la_page_404_est_stylee(): void
    {
        $this->get('/une-page-qui-n-existe-pas')->assertNotFound()
            ->assertSee('404')->assertSee("Cette page n'existe pas");
    }

    public function test_la_page_403_est_stylee(): void
    {
        [$b] = $this->creerBoutique();
        $vendeur = User::create(['boutique_id' => $b->id,
            'role_id' => Role::withoutGlobalScopes()->where(['boutique_id' => $b->id, 'nom' => 'Vendeur'])->value('id'),
            'prenom' => 'Awa', 'nom' => 'Vendeur', 'email' => 'awa@test.gn', 'password' => 'secret123']);

        $this->actingAs($vendeur)->get('/parametres')->assertForbidden()
            ->assertSee('403')->assertSee("Vous n'avez pas accès à cette page")
            ->assertDontSee('This action is unauthorized');
    }

    public function test_le_mode_maintenance_affiche_une_page_stylee(): void
    {
        Artisan::call('down', ['--retry' => 60, '--secret' => 'test-secret']);
        try {
            $this->get('/')->assertStatus(503)->assertSee('503')->assertSee('Maintenance en cours');
        } finally {
            Artisan::call('up');
        }
    }

    public function test_les_pages_500_429_419_sont_stylees(): void
    {
        $this->assertStringContainsString('Une erreur est survenue', view('errors.500')->render());
        $this->assertStringContainsString('Trop de tentatives', view('errors.429')->render());
        $this->assertStringContainsString('session a expiré', view('errors.419')->render());
    }
}
