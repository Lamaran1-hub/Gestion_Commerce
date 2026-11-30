<?php

namespace Tests\Feature;

use App\Models\JournalActivite;
use App\Models\Paiement;
use App\Models\Role;
use App\Models\User;
use App\Models\Vente;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

/** Bloc 2 de docs/PROMPT_FINALISATION.md : code personnel et changement rapide de vendeur à la caisse. */
class CodePersonnelTest extends TestCase
{
    private function equipe(string $nom = 'Boutique Test', string $email = 'admin@test.gn'): array
    {
        [$b, $admin] = $this->creerBoutique($nom, $email);
        $suffixe = 'b'.$b->id.'@test.gn';
        $creer = fn (string $prenom, string $email, string $role) => $this->dans($b, fn () => User::create(['boutique_id' => $b->id, 'prenom' => $prenom, 'nom' => 'Test',
            'email' => $email, 'password' => 'secret123', 'actif' => true, 'role_id' => Role::where('nom', $role)->value('id')]));
        $vendeur = $creer('Awa', 'awa.'.$suffixe, 'Vendeur');
        $magasinier = $creer('Boubacar', 'boubacar.'.$suffixe, 'Magasinier');
        $p = $this->produit($b, ['prix_achat' => 100_000, 'prix_vente' => 150_000], 20);

        return [$b, $admin, $vendeur, $magasinier, $p];
    }

    public function test_le_vendeur_choisit_son_code_personnel_depuis_son_profil(): void
    {
        [$b, $admin, $vendeur] = $this->equipe();

        $this->actingAs($vendeur)->get('/profil')->assertSee('id="codePersonnel"', false)->assertSee('Pas de code');
        $this->put('/profil/code-personnel', ['code_personnel' => '1234', 'code_personnel_confirmation' => '1234'])
            ->assertSessionHas('erreur', fn ($m) => str_contains($m, 'trop facile'));
        $this->put('/profil/code-personnel', ['code_personnel' => '5173', 'code_personnel_confirmation' => '5173'])->assertSessionHas('succes');
        $this->assertNotSame('5173', $vendeur->fresh()->code_personnel);
        $this->get('/profil')->assertSee('Code choisi');

        // Un magasinier (sans droit de vente) ne voit pas le bloc : inutile pour lui
        $this->flushSession();
        [, , , $magasinier] = $this->equipe('Boutique Test 2', 'admin2@test.gn');
        $this->actingAs($magasinier)->get('/profil')->assertDontSee('id="codePersonnel"', false);
    }

    public function test_code_deja_utilise_par_un_collegue_refuse(): void
    {
        [$b, $admin, $vendeur] = $this->equipe();
        $admin->forceFill(['code_personnel' => bcrypt('5173')])->save();

        $this->actingAs($vendeur)->put('/profil/code-personnel', ['code_personnel' => '5173', 'code_personnel_confirmation' => '5173'])
            ->assertSessionHas('erreur', fn ($m) => str_contains($m, 'déjà utilisé'));
    }

    public function test_changer_de_vendeur_attribue_la_vente_au_bon_vendeur(): void
    {
        [$b, $admin, $vendeur, , $p] = $this->equipe();
        $vendeur->forceFill(['code_personnel' => bcrypt('2580')])->save();
        $vendeur->update(['commission_pct' => 5]);

        // L'administrateur reste connecté sur SA PROPRE session (le code d'Awa ne doit jamais le faire devenir Awa)
        $this->actingAs($admin)->get('/caisse')->assertSee('id="modaleVendeur"', false)->assertSee('Awa Test');
        $this->post('/caisse/changer-vendeur', ['user_id' => $vendeur->id, 'code_personnel' => '0000'])
            ->assertSessionHas('erreur', fn ($m) => str_contains($m, 'Code incorrect'));
        $this->assertSame($admin->id, auth()->id());
        $this->assertNull(session('caissier_id'));

        $this->post('/caisse/changer-vendeur', ['user_id' => $vendeur->id, 'code_personnel' => '2580'])
            ->assertRedirect(route('ventes.create'))->assertSessionHas('succes', fn ($m) => str_contains($m, 'Awa Test'));
        // L'identité et les droits Laravel ne changent jamais : seule l'attribution de la prochaine vente change
        $this->assertSame($admin->id, auth()->id());
        $this->assertSame($vendeur->id, session('caissier_id'));
        $this->get('/caisse')->assertSee('Vente pour')->assertSee('Awa Test')->assertSee('Reprendre pour moi');

        // La vente est bien enregistrée au nom d'Awa (commission, objectif en dépendent), mais le paiement (tiroir)
        // reste celui de la session réellement connectée (l'administrateur, qui tient physiquement la caisse)
        $this->post('/ventes', ['lignes' => [['produit_id' => $p->id, 'quantite' => 1]], 'mode' => 'especes'])->assertSessionHas('succes');
        $v = $this->dans($b, fn () => Vente::sole());
        $this->assertSame($vendeur->id, $v->user_id);
        $paiement = $this->dans($b, fn () => Paiement::sole());
        $this->assertSame($admin->id, $paiement->user_id);
        $this->assertTrue($this->dans($b, fn () => JournalActivite::where('description', 'like', 'Changement de vendeur à la caisse : Awa Test (choisi par Admin%')->exists()));

        // Toujours l'administrateur : un gérant utilisant produits.prix_achat garde ce droit après avoir choisi Awa
        $this->get('/produits')->assertOk();
        $this->assertTrue(auth()->user()->aPermission('produits.prix_achat'));

        // « Reprendre pour moi » : sans code, revient à la session réelle
        $this->post('/caisse/reprendre-vendeur')->assertSessionHas('succes');
        $this->assertNull(session('caissier_id'));
    }

    public function test_trop_de_codes_faux_bloquent_5_minutes(): void
    {
        [$b, $admin, $vendeur] = $this->equipe();
        $vendeur->forceFill(['code_personnel' => bcrypt('2580')])->save();
        RateLimiter::clear('code-personnel:'.$vendeur->id);

        $this->actingAs($admin);
        foreach (range(1, 5) as $i) {
            $this->post('/caisse/changer-vendeur', ['user_id' => $vendeur->id, 'code_personnel' => '0000']);
        }
        $this->assertSame($admin->id, auth()->id());
        // Même le bon code est refusé pendant le blocage
        $this->post('/caisse/changer-vendeur', ['user_id' => $vendeur->id, 'code_personnel' => '2580'])
            ->assertSessionHas('erreur', fn ($m) => str_contains($m, 'Trop de codes faux') && str_contains($m, '5 min'));
        $this->assertSame($admin->id, auth()->id());
    }

    public function test_le_gerant_reinitialise_le_code_dun_employe(): void
    {
        [$b, $admin, $vendeur] = $this->equipe();
        $vendeur->forceFill(['code_personnel' => bcrypt('2580')])->save();

        $this->actingAs($admin)->get("/utilisateurs/{$vendeur->id}/edit")
            ->assertSee('Réinitialiser le code personnel')->assertSee('Awa');
        $this->delete("/utilisateurs/{$vendeur->id}/code-personnel")->assertSessionHas('succes');
        $this->assertNull($vendeur->fresh()->code_personnel);
        $this->assertTrue($this->dans($b, fn () => JournalActivite::where('description', 'like', 'Code personnel de Awa Test réinitialisé%')->exists()));
    }

    public function test_prix_dachat_jamais_affiche_a_la_caisse(): void
    {
        [$b, $admin, , , $p] = $this->equipe();

        // Même un administrateur (qui voit pourtant les prix d'achat ailleurs) ne les voit pas à la caisse :
        // l'écran de vente n'expose jamais ce chiffre, ni au vendeur ni au client qui regarde l'écran.
        $reponse = $this->actingAs($admin)->get('/caisse');
        $reponse->assertOk();
        $reponse->assertDontSee((string) $p->prix_achat);
    }
}
