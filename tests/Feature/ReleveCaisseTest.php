<?php

namespace Tests\Feature;

use App\Models\ClotureCaisse;
use App\Models\JournalActivite;
use App\Models\Role;
use App\Models\User;
use App\Services\Registre;
use App\Services\SuiviEcarts;
use Tests\TestCase;

/** Relève de caisse : le caissier qui part laisse le tiroir à un collègue, dont c'est le fond attendu. */
class ReleveCaisseTest extends TestCase
{
    private function equipe(): array
    {
        $this->travelTo(now()->setDate(2026, 11, 12)->setTime(8, 0));
        [$b, $admin] = $this->creerBoutique();
        $creer = fn (string $prenom, string $email, string $role) => $this->dans($b, fn () => User::create(['boutique_id' => $b->id, 'prenom' => $prenom, 'nom' => 'Sow',
            'email' => $email, 'password' => 'secret123', 'actif' => true, 'role_id' => Role::where('nom', $role)->value('id')]));
        $matin = $creer('Awa', 'awa@test.gn', 'Vendeur');
        $soir = $creer('Binta', 'binta@test.gn', 'Vendeur');
        $creer('Moussa', 'moussa@test.gn', 'Magasinier');   // ne vend pas : pas proposé
        $p = $this->produit($b, [], 20);   // 300 000 l'unité

        return [$b, $admin, $matin, $soir, $p];
    }

    public function test_le_caissier_du_matin_laisse_le_tiroir_a_celui_du_soir(): void
    {
        [$b, $admin, $matin, $soir, $p] = $this->equipe();

        $this->actingAs($matin)->post('/caisse/fond', ['montant' => '100 000']);
        $this->post('/ventes', ['lignes' => [['produit_id' => $p->id, 'quantite' => 1]], 'mode' => 'especes']);
        // Seuls les vendeurs dont la caisse n'est pas ouverte sont proposés
        $this->get('/caisse/cloture')->assertSee('id="remis_a"', false)->assertSee('Binta Sow — relève')->assertDontSee('Moussa Sow')->assertDontSee('Awa Sow — relève');

        // Relève sans montant laissé : refusée
        $this->post('/caisse/cloture', ['especes_comptees' => '400 000', 'remis_a' => $soir->id])
            ->assertSessionHas('erreur', fn ($m) => str_contains($m, 'Indiquez le montant laissé dans le tiroir pour Binta Sow'));
        $this->post('/caisse/cloture', ['especes_comptees' => '400 000', 'laisse_en_caisse' => '150 000', 'remis_a' => $soir->id])
            ->assertSessionHas('succes', fn ($m) => str_contains($m, 'Tiroir remis à Binta Sow avec 150 000 GNF'));
        $c = ClotureCaisse::withoutGlobalScope('boutique')->sole();
        $this->assertSame($soir->id, $c->remis_a);
        $this->get("/clotures/{$c->id}")->assertSee('Tiroir remis à Binta Sow (relève)');

        // L'après-midi : Binta retrouve le montant remis
        $this->travelTo(now()->setTime(14, 0));
        $this->flushSession();
        $this->actingAs($soir->fresh())->get('/caisse')->assertSee('id="fondReleve"', false)->assertSee('Awa Sow vous a remis 150 000 GNF')->assertSee('value="150000"', false);
        $this->post('/caisse/fond', ['montant' => '140 000'])->assertSessionHas('succes');
        $this->assertTrue($this->dans($b, fn () => JournalActivite::where('description', 'like', '%remis par Awa Sow : 150 000 GNF%')->exists()));
        $this->post('/caisse/cloture', ['especes_comptees' => '140 000', 'laisse_en_caisse' => '140 000'])->assertRedirect();
        $c2 = ClotureCaisse::withoutGlobalScope('boutique')->where('user_id', $soir->id)->sole();
        $this->get("/clotures/{$c2->id}")->assertSee('Fond de caisse (relève de Awa Sow)')
            ->assertSee('Différent de ce que Awa Sow a remis à la relève : 150 000 GNF');
        $this->assertSame(1, $this->dans($b, fn () => app(SuiviEcarts::class)->parCaissier(now()->toDateString(), now()->toDateString())
            ->firstWhere('caissier.id', $soir->id)['fonds_differents']));

        // Le lendemain : Awa a remis son tiroir, rien n'est attendu pour elle ; Binta retrouve ce qu'elle a laissé
        $this->travelTo(now()->addDay()->setTime(8, 0));
        $this->flushSession();
        $this->actingAs($matin->fresh())->get('/caisse')->assertDontSee('Laissé hier soir')->assertDontSee('id="fondReleve"', false);
        $this->flushSession();
        $this->actingAs($soir->fresh())->get('/caisse')->assertSee('Laissé hier soir : 140 000 GNF');

        $this->assertTrue(app(Registre::class)->verifier($b->fresh())['intact']);
    }

    public function test_pas_de_releve_vers_une_caisse_deja_ouverte_ou_hors_boutique(): void
    {
        [$b, $admin, $matin, $soir, $p] = $this->equipe();
        $this->actingAs($soir)->post('/caisse/fond', ['montant' => '50 000']);
        $this->flushSession();
        $this->actingAs($matin->fresh())->get('/caisse/cloture')->assertDontSee('Binta Sow — relève');
        $this->post('/caisse/cloture', ['especes_comptees' => '0', 'laisse_en_caisse' => '0', 'remis_a' => $soir->id])
            ->assertSessionHas('erreur', fn ($m) => str_contains($m, 'son tiroir est déjà ouvert'));

        [$b2, $admin2] = $this->creerBoutique('Autre', 'autre@test.gn');
        $this->post('/caisse/cloture', ['especes_comptees' => '0', 'laisse_en_caisse' => '0', 'remis_a' => $admin2->id])
            ->assertSessionHas('erreur', fn ($m) => str_contains($m, 'collègue qui prend la relève'));
        $this->post('/caisse/cloture', ['especes_comptees' => '0', 'laisse_en_caisse' => '0', 'remis_a' => $matin->id])
            ->assertSessionHas('erreur', fn ($m) => str_contains($m, 'collègue qui prend la relève'));
        $this->assertSame(0, ClotureCaisse::withoutGlobalScope('boutique')->count());
    }
}
