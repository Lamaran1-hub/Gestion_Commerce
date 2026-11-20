<?php

namespace Tests\Feature;

use App\Models\CommandeFournisseur;
use Tests\TestCase;

/** Accord du responsable sur une commande fournisseur au-delà d'un seuil configurable (même service qu'à la caisse). */
class CommandeFournisseurAccordTest extends TestCase
{
    public function test_seuil_non_configure_aucun_blocage(): void
    {
        [$b, $admin] = $this->creerBoutique();
        $p = $this->produit($b, [], 0); // prix_achat 250 000

        $this->actingAs($admin)->post('/commandes-fournisseur', ['quantites' => [$p->id => 100]])->assertSessionHas('succes');
        $this->assertSame(1, $this->dans($b, fn () => CommandeFournisseur::count()));
    }

    public function test_commande_au_dela_du_seuil_demande_l_accord(): void
    {
        [$b, $admin] = $this->creerBoutique();
        $b->update(['seuil_accord_achat' => 2_000_000]);
        $admin->forceFill(['code_accord' => bcrypt('2580')])->save();
        $p = $this->produit($b, [], 0); // prix_achat 250 000

        // Sous le seuil (5 × 250 000 = 1 250 000) : passe sans code
        $this->actingAs($admin)->post('/commandes-fournisseur', ['quantites' => [$p->id => 5]])->assertSessionHas('succes');

        // Au-dessus du seuil (10 × 250 000 = 2 500 000) sans code : refusée, rien n'est créé
        $this->post('/commandes-fournisseur', ['quantites' => [$p->id => 10]])
            ->assertSessionHas('erreur', fn ($m) => str_contains($m, 'dépasse le seuil') && str_contains($m, "l'accord d'un responsable est requis"));
        $this->assertSame(1, $this->dans($b, fn () => CommandeFournisseur::count()));

        // Mauvais code : refusé
        $this->post('/commandes-fournisseur', ['quantites' => [$p->id => 10], 'responsable_id' => $admin->id, 'code_accord' => '0000'])
            ->assertSessionHas('erreur', fn ($m) => str_contains($m, 'Code du responsable incorrect'));
        $this->assertSame(1, $this->dans($b, fn () => CommandeFournisseur::count()));

        // Bon code : la commande est enregistrée
        $this->post('/commandes-fournisseur', ['quantites' => [$p->id => 10], 'responsable_id' => $admin->id, 'code_accord' => '2580'])
            ->assertSessionHas('succes');
        $this->assertSame(2, $this->dans($b, fn () => CommandeFournisseur::count()));
        $c = $this->dans($b, fn () => CommandeFournisseur::latest('id')->first());
        $this->assertSame(2_500_000, (int) $c->total_estime);
    }
}
