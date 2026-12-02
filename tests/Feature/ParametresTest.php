<?php

namespace Tests\Feature;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ParametresTest extends TestCase
{
    public function test_la_boutique_ajoute_son_logo_et_ses_coordonnees(): void
    {
        Storage::fake('public');
        [$b, $admin] = $this->creerBoutique();

        $this->actingAs($admin)->put('/parametres', [
            'nom' => 'Quincaillerie Camara', 'telephone' => '+224 620 12 34 56', 'ville' => 'Kindia', 'tva_taux' => 18,
            'couleur' => '#8A3B12', 'tva_active' => 1, 'logo' => UploadedFile::fake()->image('logo.png', 2000, 2000),
        ])->assertSessionHas('succes');

        $b->refresh();
        $this->assertSame('Quincaillerie Camara', $b->nom);
        $this->assertTrue($b->tva_active);
        $this->assertStringStartsWith("boutiques/{$b->id}/", $b->logo);
        $this->assertStringEndsWith('.png', $b->logo, 'le format reste compatible avec les exports Excel/PDF');
        Storage::disk('public')->assertExists($b->logo);
        // Un logo bien plus grand que nécessaire (2000×2000) est réduit avant stockage (poids des pages)
        [$largeur, $hauteur] = getimagesize(Storage::disk('public')->path($b->logo));
        $this->assertLessThanOrEqual(512, max($largeur, $hauteur));

        $this->get('/tableau-de-bord')->assertSee($b->logoUrl(), false)->assertSee('--marque: #8A3B12', false);

        $this->put('/parametres', ['nom' => 'Quincaillerie Camara', 'tva_taux' => 18, 'couleur' => '#8A3B12', 'supprimer_logo' => 1]);
        $this->assertNull($b->fresh()->logo);
    }

    public function test_un_fichier_qui_n_est_pas_une_image_est_refuse(): void
    {
        [$b, $admin] = $this->creerBoutique();
        $this->actingAs($admin)->put('/parametres', [
            'nom' => 'X', 'tva_taux' => 18, 'couleur' => '#000000', 'logo' => UploadedFile::fake()->create('virus.php', 10, 'application/x-php'),
        ])->assertSessionHasErrors('logo');
    }

    public function test_seuil_accord_achat_saisi_avec_separateurs_de_milliers(): void
    {
        [$b, $admin] = $this->creerBoutique();
        $this->actingAs($admin)->put('/parametres', [
            'nom' => 'X', 'tva_taux' => 18, 'couleur' => '#000000', 'seuil_accord_achat' => '2 000 000',
        ])->assertSessionHas('succes');
        $this->assertSame(2_000_000, $b->fresh()->seuil_accord_achat);

        $this->put('/parametres', ['nom' => 'X', 'tva_taux' => 18, 'couleur' => '#000000', 'seuil_accord_achat' => ''])->assertSessionHas('succes');
        $this->assertNull($b->fresh()->seuil_accord_achat);
    }
}
