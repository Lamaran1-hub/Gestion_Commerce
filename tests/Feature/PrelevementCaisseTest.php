<?php

namespace Tests\Feature;

use App\Models\ClotureCaisse;
use App\Models\JournalActivite;
use App\Models\PrelevementCaisse;
use App\Models\Role;
use App\Models\User;
use App\Services\Registre;
use Tests\TestCase;

/** Prélèvements de caisse : le surplus du tiroir remis au responsable en journée, retiré des espèces attendues. */
class PrelevementCaisseTest extends TestCase
{
    public function test_le_vendeur_remet_le_surplus_au_responsable_avec_son_code(): void
    {
        [$b, $admin] = $this->creerBoutique();
        $b->update(['plafond_tiroir' => 500_000]);
        $admin->forceFill(['code_accord' => bcrypt('2580')])->save();
        $vendeur = $this->dans($b, fn () => User::create(['boutique_id' => $b->id, 'prenom' => 'Awa', 'nom' => 'Sow', 'email' => 'awa@test.gn',
            'password' => 'secret123', 'actif' => true, 'role_id' => Role::where('nom', 'Vendeur')->value('id')]));
        $p = $this->produit($b, [], 20);   // 300 000 l'unité

        $this->actingAs($vendeur)->post('/caisse/fond', ['montant' => '100 000']);
        // 100 000 + 300 000 : sous le plafond, pas d'alerte
        $this->post('/ventes', ['lignes' => [['produit_id' => $p->id, 'quantite' => 1]], 'mode' => 'especes']);
        $this->get('/caisse')->assertDontSee('id="alertePlafondCaisse"', false);
        // 700 000 attendus : 200 000 au-dessus du plafond
        $this->post('/ventes', ['lignes' => [['produit_id' => $p->id, 'quantite' => 1]], 'mode' => 'especes']);
        $this->get('/caisse')->assertSee('id="alertePlafondCaisse"', false)->assertSee('200 000 GNF');
        $this->get('/caisse/cloture')->assertSee('id="alertePlafond"', false)->assertSee('id="accordPrelevement"', false)->assertSee('value="200000"', false);

        // Sans code, code faux, ou plus que le tiroir : refusé
        $this->post('/caisse/prelevements', ['montant' => '200 000'])->assertSessionHas('erreur', fn ($m) => str_contains($m, 'confirmer le prélèvement'));
        $this->post('/caisse/prelevements', ['montant' => '200 000', 'responsable_id' => $admin->id, 'code_accord' => '1111'])->assertSessionHas('erreur', fn ($m) => str_contains($m, 'incorrect'));
        $this->post('/caisse/prelevements', ['montant' => '800 000', 'responsable_id' => $admin->id, 'code_accord' => '2580'])
            ->assertSessionHas('erreur', fn ($m) => str_contains($m, 'impossible de prélever'));
        $this->assertSame(0, PrelevementCaisse::withoutGlobalScope('boutique')->count());

        $this->post('/caisse/prelevements', ['montant' => '200 000', 'note' => 'Mis au coffre', 'responsable_id' => $admin->id, 'code_accord' => '2580'])
            ->assertSessionHas('succes', fn ($m) => str_contains($m, 'remis à '.$admin->nomComplet()));
        $this->assertTrue($this->dans($b, fn () => JournalActivite::where('description', 'like', 'Prélèvement de 200 000 GNF dans la caisse de Awa Sow%Mis au coffre%')->exists()));
        $this->get('/caisse')->assertDontSee('id="alertePlafondCaisse"', false);
        // Le vendeur ne peut pas annuler un prélèvement
        $prel = PrelevementCaisse::withoutGlobalScope('boutique')->sole();
        $this->get('/caisse/cloture')->assertSee('id="listePrelevements"', false)->assertSee('Mis au coffre')->assertSee('id="prelevementsBilan"', false)
            ->assertDontSee(route('clotures.prelevement.annuler', $prel), false);
        $this->delete("/caisse/prelevements/{$prel->id}")->assertSessionHas('erreur');

        // Clôture : 700 000 − 200 000 = 500 000 attendus ; le rapport Z montre le prélèvement
        $this->post('/caisse/cloture', ['especes_comptees' => '500 000'])->assertRedirect();
        $c = ClotureCaisse::withoutGlobalScope('boutique')->sole();
        $this->assertSame([500_000, 0, 200_000], [$c->especes_theoriques, $c->ecart, $c->prelevements]);
        $this->get("/clotures/{$c->id}")->assertSee('id="prelevementsZ"', false)->assertSee('− 200 000 GNF');
        // Caisse clôturée : plus de prélèvement ni d'annulation
        $this->post('/caisse/prelevements', ['montant' => '1 000', 'responsable_id' => $admin->id, 'code_accord' => '2580'])->assertSessionHas('erreur');
        $this->flushSession();
        $this->actingAs($admin)->delete("/caisse/prelevements/{$prel->id}")->assertSessionHas('erreur', fn ($m) => str_contains($m, 'rapport Z'));

        $this->assertTrue(app(Registre::class)->verifier($b->fresh())['intact']);
    }

    public function test_le_responsable_preleve_sur_sa_caisse_sans_code_et_annule_une_erreur(): void
    {
        [$b, $admin] = $this->creerBoutique();
        $p = $this->produit($b, [], 20);
        $this->actingAs($admin)->post('/ventes', ['lignes' => [['produit_id' => $p->id, 'quantite' => 1]], 'mode' => 'especes']);
        // Pas de plafond : pas d'alerte, mais le prélèvement reste possible
        $this->get('/caisse')->assertDontSee('id="alertePlafondCaisse"', false);
        $this->get('/caisse/cloture')->assertSee('id="formPrelevement"', false)->assertDontSee('id="accordPrelevement"', false);
        $this->post('/caisse/prelevements', ['montant' => '100 000'])->assertSessionHas('succes');
        $prel = PrelevementCaisse::withoutGlobalScope('boutique')->sole();
        $this->assertSame($admin->id, $prel->recu_par);
        $this->get('/caisse/cloture')->assertSee(route('clotures.prelevement.annuler', $prel), false);
        $this->delete("/caisse/prelevements/{$prel->id}")->assertSessionHas('succes');
        $this->assertSame(0, PrelevementCaisse::withoutGlobalScope('boutique')->count());
        $this->assertTrue($this->dans($b, fn () => JournalActivite::where('description', 'like', 'Prélèvement de 100 000 GNF annulé%')->exists()));

        // Plafond réglé dans les paramètres (0 = pas de plafond)
        $this->get('/parametres')->assertSee('id="plafond_tiroir"', false);
    }

    public function test_un_vendeur_d_une_autre_boutique_ne_voit_pas_les_prelevements(): void
    {
        [$b, $admin] = $this->creerBoutique();
        $p = $this->produit($b, [], 20);
        $this->actingAs($admin)->post('/ventes', ['lignes' => [['produit_id' => $p->id, 'quantite' => 1]], 'mode' => 'especes']);
        $this->post('/caisse/prelevements', ['montant' => '100 000']);
        $prel = PrelevementCaisse::withoutGlobalScope('boutique')->sole();

        [$b2, $admin2] = $this->creerBoutique('Autre', 'autre@test.gn');
        $this->flushSession();
        $this->actingAs($admin2->fresh())->delete("/caisse/prelevements/{$prel->id}")->assertNotFound();
        $this->assertSame(1, PrelevementCaisse::withoutGlobalScope('boutique')->count());
    }
}
