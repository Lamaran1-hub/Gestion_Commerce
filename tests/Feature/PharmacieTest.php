<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Services\VenteService;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Bloc 5 de docs/PROMPT_FINALISATION.md — écrans par métier, deuxième métier : Pharmacie. */
class PharmacieTest extends TestCase
{
    private function boutiquePharmacie(string $nom = 'Boutique Test', string $email = 'admin@test.gn'): array
    {
        [$b, $admin] = $this->creerBoutique($nom, $email);
        $b->update(['secteur' => 'Pharmacie']);

        return [$b->fresh(), $admin];
    }

    public function test_formulaire_ordonnance_invisible_hors_secteur_pharmacie(): void
    {
        [$b, $admin] = $this->creerBoutique('Alimentation Test');
        $b->update(['secteur' => 'Alimentation']);
        $p = $this->produit($b, [], 10);
        $vente = $this->dans($b, fn () => app(VenteService::class)->creer(['mode' => 'especes', 'montant_recu' => 300_000,
            'lignes' => [['produit_id' => $p->id, 'quantite' => 1]]]), $admin);

        $this->actingAs($admin)->post("/ventes/{$vente->id}/ordonnance", ['prescripteur' => 'Dr. Test'])->assertNotFound();
    }

    public function test_enregistrer_une_ordonnance_sur_une_vente(): void
    {
        [$b, $admin] = $this->boutiquePharmacie();
        $client = $this->dans($b, fn () => Client::create(['nom' => 'Diallo']));
        $p = $this->produit($b, ['designation' => 'Paracétamol 500mg'], 50);
        $vente = $this->dans($b, fn () => app(VenteService::class)->creer(['client_id' => $client->id, 'mode' => 'especes', 'montant_recu' => 300_000,
            'lignes' => [['produit_id' => $p->id, 'quantite' => 1]]]), $admin);

        $reponse = $this->actingAs($admin)->post("/ventes/{$vente->id}/ordonnance", [
            'prescripteur' => 'Dr. Camara', 'patient_nom' => 'Enfant de Diallo', 'numero' => 'ORD-00042',
        ]);
        $reponse->assertRedirect();
        $o = $vente->fresh()->ordonnance;
        $this->assertNotNull($o);
        $this->assertSame('Dr. Camara', $o->prescripteur);
        $this->assertSame('Enfant de Diallo', $o->patient_nom);

        // Figure sur le reçu
        $this->actingAs($admin)->get("/ventes/{$vente->id}/recu")->assertOk()->assertSee('Dr. Camara')->assertSee('ORD-00042');
    }

    public function test_modifier_une_ordonnance_existante(): void
    {
        [$b, $admin] = $this->boutiquePharmacie();
        $p = $this->produit($b, [], 50);
        $vente = $this->dans($b, fn () => app(VenteService::class)->creer(['mode' => 'especes', 'montant_recu' => 300_000,
            'lignes' => [['produit_id' => $p->id, 'quantite' => 1]]]), $admin);

        $this->actingAs($admin)->post("/ventes/{$vente->id}/ordonnance", ['prescripteur' => 'Dr. A'])->assertRedirect();
        $this->actingAs($admin)->post("/ventes/{$vente->id}/ordonnance", ['prescripteur' => 'Dr. B', 'numero' => 'ORD-2'])->assertRedirect();

        $this->assertSame(1, \App\Models\Ordonnance::where('vente_id', $vente->id)->count());
        $this->assertSame('Dr. B', $vente->fresh()->ordonnance->prescripteur);
    }

    public function test_filtre_ventes_sur_ordonnance(): void
    {
        [$b, $admin] = $this->boutiquePharmacie();
        $p = $this->produit($b, [], 50);
        $avecOrdonnance = $this->dans($b, fn () => app(VenteService::class)->creer(['mode' => 'especes', 'montant_recu' => 300_000,
            'lignes' => [['produit_id' => $p->id, 'quantite' => 1]]]), $admin);
        $sansOrdonnance = $this->dans($b, fn () => app(VenteService::class)->creer(['mode' => 'especes', 'montant_recu' => 300_000,
            'lignes' => [['produit_id' => $p->id, 'quantite' => 1]]]), $admin);
        $this->actingAs($admin)->post("/ventes/{$avecOrdonnance->id}/ordonnance", ['prescripteur' => 'Dr. Filtre']);

        $reponse = $this->actingAs($admin)->get('/ventes?ordonnance=1');
        $reponse->assertOk()->assertSee($avecOrdonnance->numero)->assertDontSee($sansOrdonnance->numero);
    }

    public function test_photo_ordonnance_protegee_hors_boutique(): void
    {
        Storage::fake('local');
        [$b1, $admin1] = $this->boutiquePharmacie('Pharmacie Un', 'admin1@test.gn');
        [$b2, $admin2] = $this->boutiquePharmacie('Pharmacie Deux', 'admin2@test.gn');
        $p = $this->produit($b1, [], 50);
        $vente = $this->dans($b1, fn () => app(VenteService::class)->creer(['mode' => 'especes', 'montant_recu' => 300_000,
            'lignes' => [['produit_id' => $p->id, 'quantite' => 1]]]), $admin1);
        $this->actingAs($admin1)->post("/ventes/{$vente->id}/ordonnance", [
            'prescripteur' => 'Dr. X', 'photo' => \Illuminate\Http\UploadedFile::fake()->image('ordonnance.jpg'),
        ])->assertRedirect();
        $o = $vente->fresh()->ordonnance;

        // Un administrateur d'une autre boutique ne peut pas voir la photo (portée boutique)
        $this->actingAs($admin2)->get("/ordonnances/{$o->id}/photo")->assertNotFound();
        $this->actingAs($admin1)->get("/ordonnances/{$o->id}/photo")->assertOk();
    }
}
