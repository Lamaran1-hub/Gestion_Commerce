<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Fournisseur;
use App\Models\Role;
use App\Models\User;
use App\Services\VenteService;
use Tests\TestCase;

/** Recherche globale (Ctrl+K) : données de la boutique seulement, selon les droits de l'utilisateur. */
class RechercheGlobaleTest extends TestCase
{
    private function titres($reponse): array
    {
        return collect($reponse->json('groupes'))->pluck('titre')->all();
    }

    private function libelles($reponse, string $titre): array
    {
        return collect(collect($reponse->json('groupes'))->firstWhere('titre', $titre)['resultats'] ?? [])->pluck('libelle')->all();
    }

    public function test_trouve_produits_clients_ventes_et_fournisseurs(): void
    {
        [$b, $admin] = $this->creerBoutique();
        $riz = $this->produit($b, ['designation' => 'Riz parfumé 25 kg', 'code_barre' => '6130000000109']);
        $this->dans($b, function () {
            Client::create(['nom' => 'Bah', 'prenom' => 'Mariama', 'telephone' => '+224 628 33 44 55']);
            Client::create(['nom' => 'Sow', 'prenom' => 'Ibrahima', 'telephone' => '620 11 22 33']);
            Fournisseur::create(['nom' => 'Ciments de Guinée', 'telephone' => '622 77 88 99']);
        });
        $vente = $this->dans($b, fn () => app(VenteService::class)->creer(['lignes' => [['produit_id' => $riz->id, 'quantite' => 1]], 'mode' => 'especes']), $admin);
        // Une autre boutique a les mêmes noms : jamais montrée
        [$autre] = $this->creerBoutique('Autre', 'autre@test.gn');
        $this->produit($autre, ['designation' => 'Riz de l\'autre boutique']);
        $this->dans($autre, fn () => Client::create(['nom' => 'Bah', 'prenom' => 'Mariama', 'telephone' => '628 33 44 55']));

        $this->actingAs($admin);
        $this->assertSame(['Riz parfumé 25 kg'], $this->libelles($this->getJson('/recherche?q=riz'), 'Produits'));
        $this->assertSame(['Riz parfumé 25 kg'], $this->libelles($this->getJson('/recherche?q=6130000000109'), 'Produits'));
        // Téléphone tapé sans espaces, nom et prénom dans n'importe quel ordre
        $this->assertSame(['Mariama Bah'], $this->libelles($this->getJson('/recherche?q=628334455'), 'Clients'));
        $this->assertSame(['Mariama Bah'], $this->libelles($this->getJson('/recherche?q=bah mariama'), 'Clients'));
        $this->assertSame([$vente->numero], $this->libelles($this->getJson('/recherche?q='.substr($vente->numero, -5)), 'Ventes'));
        $this->assertSame(['Ciments de Guinée'], $this->libelles($this->getJson('/recherche?q=ciment'), 'Fournisseurs'));
        $this->assertSame(route('clients.show', $this->dans($b, fn () => Client::where('nom', 'Bah')->sole())),
            collect($this->getJson('/recherche?q=mariama')->json('groupes.0.resultats'))->first()['url']);
        $this->assertSame([], $this->getJson('/recherche?q=r')->json('groupes'));
        $this->assertSame([], $this->getJson('/recherche?q=introuvable')->json('groupes'));

        // Bouton et fenêtre de recherche dans la barre du haut
        $this->get('/tableau-de-bord')->assertSee('data-ouvrir-recherche', false)->assertSee('id="modaleRecherche"', false);
    }

    public function test_seulement_ce_que_l_utilisateur_a_le_droit_de_voir(): void
    {
        [$b] = $this->creerBoutique();
        $this->produit($b, ['designation' => 'Ciment 50 kg']);
        $this->dans($b, function () {
            Client::create(['nom' => 'Ciment Kaba', 'telephone' => '623958050']);
            Fournisseur::create(['nom' => 'Ciments de Guinée']);
        });
        $vendeur = User::create(['boutique_id' => $b->id, 'prenom' => 'Awa', 'nom' => 'Camara', 'email' => 'awa@test.gn', 'password' => 'secret123',
            'role_id' => Role::withoutGlobalScope('boutique')->where('boutique_id', $b->id)->where('nom', 'Vendeur')->value('id')]);
        $titres = $this->titres($this->actingAs($vendeur)->getJson('/recherche?q=ciment'));
        $this->assertNotContains('Fournisseurs', $titres, 'Un vendeur ne gère pas les fournisseurs');
        $this->assertContains('Produits', $titres);
        $this->getJson('/recherche?q=ciment')->assertOk();
        $this->post('/deconnexion');
        $this->getJson('/recherche?q=ciment')->assertUnauthorized();
    }
}
