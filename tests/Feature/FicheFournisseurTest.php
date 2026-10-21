<?php

namespace Tests\Feature;

use App\Models\Fournisseur;
use App\Models\Role;
use App\Models\User;
use Tests\TestCase;

class FicheFournisseurTest extends TestCase
{
    public function test_la_fiche_montre_receptions_dette_et_produits_fournis(): void
    {
        [$b, $admin] = $this->creerBoutique();
        $f = $this->dans($b, fn () => Fournisseur::create(['nom' => 'Ciments de Guinée', 'contact' => 'M. Camara', 'telephone' => '622000222']));
        $p = $this->produit($b, ['designation' => 'Ciment 50 kg', 'fournisseur_id' => $f->id], 0);

        $this->actingAs($admin)->post('/approvisionnements', [
            'fournisseur_id' => $f->id, 'date_appro' => now()->toDateString(),
            'lignes' => [['produit_id' => $p->id, 'quantite' => 10, 'prix_achat_unitaire' => '80 000']],
            'reglement' => 'credit', 'echeance' => now()->addDays(30)->toDateString(),
        ])->assertSessionHasNoErrors();

        $this->get("/fournisseurs/{$f->id}")->assertOk()
            ->assertSee('Ciments de Guinée')->assertSee('M. Camara')
            ->assertSee('Ciment 50 kg')
            ->assertSee('800 000')            // total acheté et reste à payer
            ->assertSee('Reste 800 000', false)
            ->assertSee(route('approvisionnements.create', ['fournisseur_id' => $f->id]), false);

        // La liste mène à la fiche, et « Nouvelle réception » y présélectionne le fournisseur
        $this->get('/fournisseurs')->assertSee(route('fournisseurs.show', $f), false);
        $this->get('/approvisionnements/create?fournisseur_id='.$f->id)->assertOk()
            ->assertSee('value="'.$f->id.'" selected', false);
    }

    public function test_fiche_vide_et_reservee_a_qui_gere_les_fournisseurs(): void
    {
        [$b, $admin] = $this->creerBoutique();
        $f = $this->dans($b, fn () => Fournisseur::create(['nom' => 'Nouveau grossiste']));

        $this->actingAs($admin)->get("/fournisseurs/{$f->id}")->assertOk()
            ->assertSee('Aucune réception de ce fournisseur')->assertSee('Aucun produit rattaché');

        $vendeur = User::create(['boutique_id' => $b->id, 'role_id' => Role::withoutGlobalScopes()->where(['boutique_id' => $b->id, 'nom' => 'Vendeur'])->value('id'),
            'prenom' => 'Test', 'nom' => 'Vendeur', 'email' => 'v@test.gn', 'password' => 'secret123']);
        $this->actingAs($vendeur)->get("/fournisseurs/{$f->id}")->assertForbidden();

        // Le fournisseur d'une autre boutique reste invisible
        [$autre, $adminAutre] = $this->creerBoutique('Autre', 'autre@test.gn');
        $this->actingAs($adminAutre)->get("/fournisseurs/{$f->id}")->assertNotFound();
    }
}
