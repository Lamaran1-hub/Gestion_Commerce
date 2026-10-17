<?php

namespace Tests\Feature;

use App\Models\Campagne;
use App\Models\Devis;
use App\Models\Role;
use App\Models\User;
use App\Services\Campagnes;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Campagnes publicitaires : lien suivi vers la vitrine, visites, commandes rattachées, ventes conclues et rentabilité. */
class CampagnesTest extends TestCase
{
    public function test_lien_suivi_visites_commandes_et_rentabilite(): void
    {
        Notification::fake();
        [$b, $admin] = $this->creerBoutique();
        $b->update(['vitrine_active' => true, 'telephone' => '622 00 00 00']);
        $huile = $this->produit($b, ['designation' => 'Huile 5 L', 'prix_achat' => 60_000, 'prix_vente' => 100_000], 20);
        $pagne = $this->produit($b, ['designation' => 'Pagne wax', 'prix_achat' => 100_000, 'prix_vente' => 150_000], 20);

        $this->actingAs($admin)->post('/campagnes', ['nom' => 'Tabaski Facebook', 'canal' => 'facebook', 'budget' => '100 000',
            'message' => 'Pagnes de fête : livraison gratuite', 'debut' => now()->toDateString(), 'produits' => [$pagne->id]])
            ->assertRedirect('/campagnes')->assertSessionHas('succes');
        $c = $this->dans($b, fn () => Campagne::with('produits')->sole());
        $this->assertSame([100_000, [$pagne->id]], [$c->budget, $c->produits->pluck('id')->all()]);
        $this->assertMatchesRegularExpression('/^[a-z2-9]{6}$/', $c->code);

        // Visiteur venu par le lien : compté une fois, bandeau, produit mis en avant en tête
        $this->post('/deconnexion');
        $this->get("/vitrine/{$b->slug}?c={$c->code}")->assertOk()->assertSee('Pagnes de fête : livraison gratuite')
            ->assertSeeInOrder(['Pagne wax', 'Huile 5 L'])->assertSee('une'.chr(92).'u0022:true', false);
        $this->get("/vitrine/{$b->slug}?c={$c->code}");
        $this->get("/vitrine/{$b->slug}?c=inconnu")->assertOk();
        $this->assertSame(1, $c->fresh()->visites);

        // Sa commande est rattachée à la campagne
        $this->post("/vitrine/{$b->slug}/commande", $this->humain() + ['nom' => 'Mariama', 'telephone' => '620 11 22 33',
            'lignes' => [['produit_id' => $pagne->id, 'quantite' => 2]]])->assertRedirect("/vitrine/{$b->slug}/merci");
        $d = $this->dans($b, fn () => Devis::sole());
        $this->assertSame($c->id, $d->campagne_id);

        // Commande confirmée et transformée en vente : chiffre d'affaires et rentabilité
        $this->actingAs($admin)->post("/devis/{$d->id}/vente", ['mode' => 'especes'])->assertSessionHas('succes');
        $r = $this->dans($b, fn () => app(Campagnes::class)->resultats(Campagne::all()))[$c->id];
        $this->assertSame([1, 1, 1, 300_000, 100.0, 100_000, 3.0], [$r['visites'], $r['commandes'], $r['ventes'], $r['ca'], $r['taux'], $r['cout_commande'], $r['retour']]);
        $this->get('/campagnes')->assertOk()->assertSee('Tabaski Facebook')->assertSee('300 000 GNF')->assertSee('3 GNF vendus pour 1 GNF')
            ->assertSee("/vitrine/{$b->slug}?c={$c->code}", false);
        $this->get("/devis?campagne={$c->id}")->assertOk()->assertSee($d->numero)->assertSee('Commandes venues de la campagne');
        $this->get("/devis/{$d->id}")->assertSee('Venue de la campagne')->assertSee('Tabaski Facebook');

        // Une campagne qui a apporté des commandes ne se supprime pas ; arrêtée, son lien ne compte plus rien
        $this->delete("/campagnes/{$c->id}")->assertSessionHas('erreur');
        $this->post("/campagnes/{$c->id}/basculer")->assertSessionHas('succes');
        $this->assertFalse($c->fresh()->actif);
        $this->post('/deconnexion');
        $this->flushSession();
        cache()->flush(); // limite anti-abus des commandes en ligne : autre visiteur
        $this->get("/vitrine/{$b->slug}?c={$c->code}")->assertOk()->assertDontSee('Pagnes de fête');
        $this->post("/vitrine/{$b->slug}/commande", $this->humain() + ['nom' => 'Binta', 'telephone' => '620 44 55 66',
            'lignes' => [['produit_id' => $huile->id, 'quantite' => 1]]])->assertRedirect("/vitrine/{$b->slug}/merci");
        $this->assertSame([1, null], [$c->fresh()->visites, $this->dans($b, fn () => Devis::latest('id')->first())->campagne_id]);
    }

    public function test_acces_reserve_et_campagnes_isolees_par_boutique(): void
    {
        [$b, $admin] = $this->creerBoutique();
        [$autre, $adminAutre] = $this->creerBoutique('Autre', 'autre@test.gn');
        $vendeur = User::create(['boutique_id' => $b->id, 'prenom' => 'Awa', 'nom' => 'Camara', 'email' => 'awa@test.gn', 'password' => 'secret123',
            'role_id' => Role::withoutGlobalScope('boutique')->where('boutique_id', $b->id)->where('nom', 'Vendeur')->value('id')]);
        $this->actingAs($vendeur)->get('/campagnes')->assertForbidden();

        $this->actingAs($admin)->post('/campagnes', ['nom' => 'Statut WhatsApp', 'canal' => 'whatsapp', 'debut' => now()->toDateString()])->assertSessionHas('succes');
        $c = $this->dans($b, fn () => Campagne::sole());
        $this->post('/campagnes', ['nom' => 'Mauvaise', 'canal' => 'whatsapp', 'debut' => now()->toDateString(), 'fin' => now()->subDay()->toDateString()])
            ->assertSessionHasErrors('fin');
        $this->actingAs($adminAutre)->put("/campagnes/{$c->id}", ['nom' => 'Piratée', 'canal' => 'sms', 'debut' => now()->toDateString()])->assertNotFound();
        $this->delete("/campagnes/{$c->id}")->assertNotFound();
        $this->assertSame('Statut WhatsApp', $c->fresh()->nom);

        // Sans commande, une campagne se supprime ; formule sans vitrine : page indisponible
        $this->actingAs($admin)->delete("/campagnes/{$c->id}")->assertSessionHas('succes');
        [$petite, $adminPetite] = $this->creerBoutique('Petite', 'petite@test.gn', false);
        $this->actingAs($adminPetite)->get('/campagnes')->assertForbidden();
    }
}
