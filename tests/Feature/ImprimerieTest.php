<?php

namespace Tests\Feature;

use App\Models\Client;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Bloc 5 de docs/PROMPT_FINALISATION.md — écrans par métier, sixième métier : Imprimerie. */
class ImprimerieTest extends TestCase
{
    private function boutiqueImprimerie(): array
    {
        [$b, $admin] = $this->creerBoutique();
        $b->update(['secteur' => 'Imprimerie']);

        return [$b->fresh(), $admin];
    }

    public function test_ecran_invisible_hors_secteur_imprimerie(): void
    {
        [$b, $admin] = $this->creerBoutique('École Test');
        $b->update(['secteur' => 'École']);

        $this->actingAs($admin)->get('/imprimerie')->assertNotFound();
    }

    public function test_parcours_complet_jusqua_facturation(): void
    {
        Storage::fake('local');
        [$b, $admin] = $this->boutiqueImprimerie();
        $client = $this->dans($b, fn () => Client::create(['nom' => 'Barry', 'telephone' => '620556677']));
        $carte = $this->produit($b, ['designation' => 'Cartes de visite (lot de 500)', 'prix_achat' => 50_000, 'prix_vente' => 150_000], 999);

        $r = $this->actingAs($admin)->post('/imprimerie', [
            'client_id' => $client->id, 'description' => 'Cartes de visite recto/verso, pelliculage mat', 'quantite' => 500,
        ]);
        $r->assertRedirect();
        $c = \App\Models\CommandeImpression::firstOrFail();
        $this->assertSame('recue', $c->statut);

        $this->actingAs($admin)->post("/imprimerie/{$c->id}/devis", ['lignes' => [['produit_id' => $carte->id, 'quantite' => 1]]])->assertRedirect();
        $c = $c->fresh();
        $this->assertSame('devis', $c->statut);
        $this->assertNotNull($c->devis_id);

        // Impossible de passer en impression sans BAT validé
        $this->actingAs($admin)->post("/imprimerie/{$c->id}/statut", ['statut' => 'en_impression'])->assertSessionHas('erreur');

        $this->actingAs($admin)->post("/imprimerie/{$c->id}/bat", ['fichier' => \Illuminate\Http\UploadedFile::fake()->image('bat.jpg')])->assertRedirect();
        $c = $c->fresh();
        $this->assertSame('bat_envoye', $c->statut);
        $this->assertNotNull($c->bat_fichier);

        $this->actingAs($admin)->post("/imprimerie/{$c->id}/bat/validation", ['valide' => 1])->assertRedirect();
        $c = $c->fresh();
        $this->assertSame('bat_valide', $c->statut);
        $this->assertNotNull($c->bat_valide_le);

        $this->actingAs($admin)->post("/imprimerie/{$c->id}/statut", ['statut' => 'en_impression'])->assertRedirect();
        $this->actingAs($admin)->post("/imprimerie/{$c->id}/statut", ['statut' => 'prete'])->assertRedirect();

        $this->actingAs($admin)->post("/imprimerie/{$c->id}/facturer", ['mode' => 'especes'])->assertRedirect();
        $c = $c->fresh();
        $this->assertSame('livree', $c->statut);
        $this->assertSame(998.0, $carte->fresh()->stock);
    }

    public function test_bat_refuse_renvoie_au_devis(): void
    {
        [$b, $admin] = $this->boutiqueImprimerie();
        $p = $this->produit($b, [], 10);
        $c = $this->dans($b, fn () => \App\Models\CommandeImpression::create(['numero' => 'IMP-1', 'description' => 'Flyers A5', 'user_id' => $admin->id]));
        $this->actingAs($admin)->post("/imprimerie/{$c->id}/devis", ['lignes' => [['produit_id' => $p->id, 'quantite' => 1]]]);
        $this->actingAs($admin)->post("/imprimerie/{$c->id}/bat", []);

        $this->actingAs($admin)->post("/imprimerie/{$c->id}/bat/validation", ['valide' => 0, 'note' => 'Logo trop petit'])->assertRedirect();
        $c = $c->fresh();
        $this->assertSame('devis', $c->statut);
        $this->assertSame('Logo trop petit', $c->bat_note);
    }

    public function test_impossible_de_facturer_sans_bat_valide(): void
    {
        [$b, $admin] = $this->boutiqueImprimerie();
        $p = $this->produit($b, [], 10);
        $c = $this->dans($b, fn () => \App\Models\CommandeImpression::create(['numero' => 'IMP-1', 'description' => 'Banderole', 'user_id' => $admin->id]));
        $this->actingAs($admin)->post("/imprimerie/{$c->id}/devis", ['lignes' => [['produit_id' => $p->id, 'quantite' => 1]]]);

        $this->actingAs($admin)->post("/imprimerie/{$c->id}/facturer", ['mode' => 'especes'])->assertSessionHas('erreur');
    }
}
