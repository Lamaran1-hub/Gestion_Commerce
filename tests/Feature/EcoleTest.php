<?php

namespace Tests\Feature;

use App\Models\ClasseEcole;
use App\Models\Client;
use Tests\TestCase;

/** Bloc 5 de docs/PROMPT_FINALISATION.md — écrans par métier, cinquième métier : École. */
class EcoleTest extends TestCase
{
    private function boutiqueEcole(): array
    {
        [$b, $admin] = $this->creerBoutique();
        $b->update(['secteur' => 'École']);

        return [$b->fresh(), $admin];
    }

    public function test_ecran_invisible_hors_secteur_ecole(): void
    {
        [$b, $admin] = $this->creerBoutique('Restaurant Test');
        $b->update(['secteur' => 'Restaurant / maquis']);

        $this->actingAs($admin)->get('/ecole/eleves')->assertNotFound();
    }

    public function test_inscription_cree_eleve_client_et_echeancier_mensuel(): void
    {
        [$b, $admin] = $this->boutiqueEcole();
        $classe = $this->dans($b, fn () => ClasseEcole::create(['nom' => 'CM2 A']));
        $frais = $this->produit($b, ['designation' => 'Frais de scolarité', 'prix_achat' => 0, 'prix_vente' => 900_000], 999_999);

        $reponse = $this->actingAs($admin)->post('/ecole/eleves', [
            'classe_ecole_id' => $classe->id, 'parent_nom' => 'Mamadou Diallo', 'parent_telephone' => '620112233',
            'nom' => 'Diallo', 'prenom' => 'Aïssatou', 'produit_id' => $frais->id, 'montant' => '900 000',
            'tranches' => 9, 'premiere_echeance' => now()->toDateString(),
        ]);
        $reponse->assertRedirect();

        $eleve = \App\Models\Eleve::firstOrFail();
        $this->assertSame('Aïssatou Diallo', $eleve->nomComplet());
        $this->assertSame('CM2 A', $eleve->classe->nom);
        $this->assertNotNull($eleve->client_id);
        $this->assertSame('Mamadou Diallo', $eleve->responsable->nomComplet());
        $this->assertSame(900_000, $eleve->vente->total_ttc);
        $this->assertSame(0, $eleve->vente->montant_paye);
        $this->assertSame(9, $eleve->vente->echeances()->count());
        $this->assertSame(100_000, $eleve->vente->echeances()->first()->montant);
    }

    public function test_inscription_avec_un_responsable_existant(): void
    {
        [$b, $admin] = $this->boutiqueEcole();
        $classe = $this->dans($b, fn () => ClasseEcole::create(['nom' => 'CP']));
        $parent = $this->dans($b, fn () => Client::create(['nom' => 'Camara', 'telephone' => '620998877']));
        $frais = $this->produit($b, ['designation' => 'Frais de scolarité', 'prix_achat' => 0, 'prix_vente' => 600_000], 999_999);

        $this->actingAs($admin)->post('/ecole/eleves', [
            'classe_ecole_id' => $classe->id, 'client_id' => $parent->id,
            'nom' => 'Camara', 'produit_id' => $frais->id, 'montant' => '600 000',
            'tranches' => 6, 'premiere_echeance' => now()->toDateString(),
        ])->assertRedirect();

        $eleve = \App\Models\Eleve::firstOrFail();
        $this->assertSame($parent->id, $eleve->client_id);
        $this->assertSame(1, Client::count());   // pas de doublon créé
    }

    public function test_liste_des_impayes_par_classe(): void
    {
        [$b, $admin] = $this->boutiqueEcole();
        $classe = $this->dans($b, fn () => ClasseEcole::create(['nom' => '6ème']));
        $frais = $this->produit($b, ['designation' => 'Frais de scolarité', 'prix_achat' => 0, 'prix_vente' => 400_000], 999_999);
        $this->actingAs($admin)->post('/ecole/eleves', [
            'classe_ecole_id' => $classe->id, 'parent_nom' => 'Soumah', 'nom' => 'Soumah', 'produit_id' => $frais->id,
            'montant' => '400 000', 'tranches' => 4, 'premiere_echeance' => now()->toDateString(),
        ]);

        $this->actingAs($admin)->get('/ecole/impayes')->assertOk()->assertSee('6ème')->assertSee('Soumah');
    }

    public function test_renouvellement_refuse_si_frais_en_cours_non_soldes(): void
    {
        [$b, $admin] = $this->boutiqueEcole();
        $classe = $this->dans($b, fn () => ClasseEcole::create(['nom' => 'CE1']));
        $frais = $this->produit($b, ['designation' => 'Frais de scolarité', 'prix_achat' => 0, 'prix_vente' => 300_000], 999_999);
        $this->actingAs($admin)->post('/ecole/eleves', [
            'classe_ecole_id' => $classe->id, 'parent_nom' => 'Bah', 'nom' => 'Bah', 'produit_id' => $frais->id,
            'montant' => '300 000', 'tranches' => 3, 'premiere_echeance' => now()->toDateString(),
        ]);
        $eleve = \App\Models\Eleve::firstOrFail();

        $this->actingAs($admin)->post("/ecole/eleves/{$eleve->id}/renouveler", [
            'produit_id' => $frais->id, 'montant' => '300 000', 'tranches' => 3, 'premiere_echeance' => now()->toDateString(),
        ])->assertSessionHas('erreur');
    }
}
