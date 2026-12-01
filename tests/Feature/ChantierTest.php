<?php

namespace Tests\Feature;

use Tests\TestCase;

/** Bloc 5 de docs/PROMPT_FINALISATION.md — écrans par métier, septième et dernier métier : BTP / bureau d'études. */
class ChantierTest extends TestCase
{
    private function boutiqueBtp(string $nom = 'Boutique Test', string $email = 'admin@test.gn'): array
    {
        [$b, $admin] = $this->creerBoutique($nom, $email);
        $b->update(['secteur' => 'BTP / chantiers']);

        return [$b->fresh(), $admin];
    }

    public function test_ecran_invisible_hors_secteur_btp(): void
    {
        [$b, $admin] = $this->creerBoutique('Imprimerie Test');
        $b->update(['secteur' => 'Imprimerie']);

        $this->actingAs($admin)->get('/chantiers')->assertNotFound();
    }

    public function test_ouverture_chantier_et_premiere_situation(): void
    {
        [$b, $admin] = $this->boutiqueBtp();
        $prestation = $this->produit($b, ['designation' => 'Situation de travaux', 'prix_achat' => 0, 'prix_vente' => 0], 999_999);

        $r = $this->actingAs($admin)->post('/chantiers', [
            'client_nom' => 'Chantier Keita', 'client_telephone' => '620556677',
            'nom' => 'Villa Keita', 'montant_marche' => '10 000 000',
        ]);
        $r->assertRedirect();
        $chantier = \App\Models\Chantier::firstOrFail();
        $this->assertSame('Chantier Keita', $chantier->client->nomComplet());
        $this->assertSame(10_000_000, $chantier->montant_marche);

        // Première situation : 30 % d'avancement
        $this->actingAs($admin)->post("/chantiers/{$chantier->id}/situations", ['avancement_pct' => 30, 'date' => now()->toDateString()])->assertRedirect();
        $situation = $chantier->situations()->first();
        $this->assertSame(30.0, $situation->avancement_pct);
        $this->assertSame(3_000_000, $situation->montant_situation);

        $this->actingAs($admin)->post("/situations/{$situation->id}/facturer", ['produit_id' => $prestation->id, 'mode' => 'especes', 'montant_recu' => 0])->assertRedirect();
        $situation = $situation->fresh();
        $this->assertNotNull($situation->vente_id);
        $this->assertSame(3_000_000, $situation->vente->total_ttc);

        // Deuxième situation : 70 % cumulé → facture seulement la différence (40 %)
        $this->actingAs($admin)->post("/chantiers/{$chantier->id}/situations", ['avancement_pct' => 70, 'date' => now()->toDateString()])->assertRedirect();
        $deuxieme = $chantier->fresh()->situations->last();
        $this->assertSame(4_000_000, $deuxieme->montant_situation);
    }

    public function test_avancement_doit_etre_superieur_au_precedent(): void
    {
        [$b, $admin] = $this->boutiqueBtp();
        $this->actingAs($admin)->post('/chantiers', ['client_nom' => 'Client A', 'nom' => 'Hangar', 'montant_marche' => '5 000 000']);
        $chantier = \App\Models\Chantier::firstOrFail();
        $this->actingAs($admin)->post("/chantiers/{$chantier->id}/situations", ['avancement_pct' => 50, 'date' => now()->toDateString()]);

        $this->actingAs($admin)->post("/chantiers/{$chantier->id}/situations", ['avancement_pct' => 40, 'date' => now()->toDateString()])->assertSessionHas('erreur');
    }

    public function test_cloisonnement_entre_boutiques_sur_une_situation(): void
    {
        [$b1, $admin1] = $this->boutiqueBtp('Boutique Un', 'admin1@test.gn');
        [$b2, $admin2] = $this->boutiqueBtp('Boutique Deux', 'admin2@test.gn');
        $this->actingAs($admin1)->post('/chantiers', ['client_nom' => 'Client Un', 'nom' => 'Chantier Un', 'montant_marche' => '1 000 000']);
        $chantier = \App\Models\Chantier::firstOrFail();
        $this->actingAs($admin1)->post("/chantiers/{$chantier->id}/situations", ['avancement_pct' => 50, 'date' => now()->toDateString()]);
        $situation = $chantier->situations()->first();
        $p2 = $this->produit($b2, [], 10);

        // Un administrateur d'une autre boutique ne doit jamais pouvoir facturer cette situation
        $this->actingAs($admin2)->post("/situations/{$situation->id}/facturer", ['produit_id' => $p2->id, 'mode' => 'especes'])->assertNotFound();
    }
}
