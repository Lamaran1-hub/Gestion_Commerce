<?php

namespace Tests\Feature;

use App\Models\AvanceSalaire;
use App\Models\ChargeFixe;
use App\Models\Depense;
use App\Models\Role;
use App\Models\User;
use Tests\TestCase;

/** Avances sur salaire : sortie de caisse le jour même, plafond du salaire, retenue au paiement du salaire, sans double comptage. */
class AvancesSalaireTest extends TestCase
{
    private function employe($b, string $prenom = 'Awa', string $email = 'awa@test.gn'): User
    {
        return $this->dans($b, fn () => User::create(['boutique_id' => $b->id, 'prenom' => $prenom, 'nom' => 'Sow', 'email' => $email,
            'password' => 'secret123', 'actif' => true, 'role_id' => Role::where('nom', 'Vendeur')->value('id')]));
    }

    public function test_avance_puis_retenue_sur_le_salaire(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 10)->setTime(10, 0));
        [$b, $admin] = $this->creerBoutique();
        $awa = $this->employe($b);

        // Le salaire est déclaré en charge fixe, rattaché à l'employée
        $this->actingAs($admin)->post('/charges-fixes', ['motif' => 'Salaire Awa', 'montant' => '1 500 000', 'jour' => 28, 'categorie' => 'Salaires',
            'mode' => 'especes', 'employe_id' => $awa->id])->assertSessionHas('succes');
        $charge = $this->dans($b, fn () => ChargeFixe::sole());
        $this->assertSame($awa->id, $charge->employe_id);
        $this->get('/depenses')->assertOk()->assertSee('Avances sur salaire')->assertSee('salaire de Awa');

        // Deux avances dans le mois
        $this->post('/avances-salaire', ['employe_id' => $awa->id, 'montant' => '300 000', 'mode' => 'especes', 'motif' => 'Frais médicaux'])
            ->assertRedirect()->assertSessionHas('succes')->assertSessionHas('bon_avance');
        $this->post('/avances-salaire', ['employe_id' => $awa->id, 'montant' => '200 000', 'mode' => 'orange_money']);
        $this->assertSame(500_000, $this->dans($b, fn () => (int) AvanceSalaire::enCours()->sum('montant')));
        $this->assertSame(500_000, $this->dans($b, fn () => (int) Depense::sum('montant')), "l'argent est sorti le jour de l'avance");

        // Plafond : jamais plus que le salaire du mois
        $this->post('/avances-salaire', ['employe_id' => $awa->id, 'montant' => '1 200 000', 'mode' => 'especes'])
            ->assertSessionHas('erreur', fn ($m) => str_contains($m, 'il ne reste que 1 000 000 GNF'));

        $page = $this->get('/depenses')->assertSee('Awa Sow')->assertSee('reste à toucher')->assertSee('1 000 000 GNF')
            ->assertSee("d'avance(s) : net à verser", false);
        $page->assertSee('value="1 000 000"', false);   // « Payer » propose le net

        // Bon d'avance à faire signer
        $avance = $this->dans($b, fn () => AvanceSalaire::orderBy('id')->first());
        $this->get("/avances-salaire/{$avance->id}/bon")->assertOk()->assertSee("BON D'AVANCE SUR SALAIRE", false)
            ->assertSee('300 000 GNF')->assertSee('Frais médicaux')->assertSee('Reste à toucher ce mois');

        // La dépense d'une avance se gère depuis le bloc Avances, pas depuis la liste
        $this->delete("/depenses/{$avance->depense_id}")->assertSessionHas('erreur', fn ($m) => str_contains($m, 'avance sur salaire'));

        // Paiement du salaire : net versé, avances retenues, total « Salaires » du mois = salaire
        $this->post('/depenses', ['charge_fixe_id' => $charge->id, 'motif' => 'Salaire Awa — novembre 2026', 'categorie' => 'Salaires',
            'montant' => '1 000 000', 'mode' => 'especes', 'date_depense' => now()->toDateString()])
            ->assertSessionHas('succes', fn ($m) => str_contains($m, '500 000 GNF d\'avances retenues'));
        $salaire = $this->dans($b, fn () => Depense::where('charge_fixe_id', $charge->id)->sole());
        $this->assertSame(0, $this->dans($b, fn () => AvanceSalaire::enCours()->count()));
        $this->assertSame(2, $this->dans($b, fn () => AvanceSalaire::where('retenue_depense_id', $salaire->id)->count()));
        $this->assertSame(1_500_000, $this->dans($b, fn () => (int) Depense::where('categorie', 'Salaires')->sum('montant')));
        $this->assertStringContainsString('Net versé après 500 000 GNF', $salaire->note);

        // Une avance retenue ne s'annule plus
        $this->delete("/avances-salaire/{$avance->id}")->assertSessionHas('erreur', fn ($m) => str_contains($m, 'déjà été retenue'));

        // Supprimer le paiement du salaire remet les avances à retenir
        $this->delete("/depenses/{$salaire->id}")->assertSessionHas('succes');
        $this->assertSame(2, $this->dans($b, fn () => AvanceSalaire::enCours()->count()));
    }

    public function test_salaire_entierement_avance_et_annulation(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 10)->setTime(10, 0));
        [$b, $admin] = $this->creerBoutique();
        $awa = $this->employe($b);
        $charge = $this->dans($b, fn () => ChargeFixe::create(['motif' => 'Salaire Awa', 'montant' => 800_000, 'jour' => 28, 'mode' => 'especes', 'employe_id' => $awa->id]));

        $this->actingAs($admin)->post('/avances-salaire', ['employe_id' => $awa->id, 'montant' => '800 000', 'mode' => 'especes'])->assertSessionHas('succes');
        // Salaire déjà tout versé : le paiement du mois est de 0 et ne fait que retenir les avances
        $this->post('/depenses', ['charge_fixe_id' => $charge->id, 'motif' => 'Salaire Awa', 'montant' => '0', 'mode' => 'especes', 'date_depense' => now()->toDateString()])
            ->assertSessionHas('succes');
        $this->assertSame(800_000, $this->dans($b, fn () => (int) Depense::sum('montant')));
        $this->get('/depenses')->assertSee('payée');

        // Sans salaire déclaré, l'avance reste possible ; elle s'annule tant qu'elle n'est pas retenue
        $binta = $this->employe($b, 'Binta', 'binta@test.gn');
        $this->post('/avances-salaire', ['employe_id' => $binta->id, 'montant' => '50 000', 'mode' => 'especes']);
        $this->get('/depenses')->assertSee('salaire non déclaré en charge fixe');
        $a = $this->dans($b, fn () => AvanceSalaire::where('employe_id', $binta->id)->sole());
        $this->delete("/avances-salaire/{$a->id}")->assertSessionHas('succes');
        $this->assertNull($this->dans($b, fn () => Depense::find($a->depense_id)));
        $this->assertNull($this->dans($b, fn () => AvanceSalaire::find($a->id)));
    }

    public function test_droits_et_isolation(): void
    {
        [$b, $admin] = $this->creerBoutique();
        $awa = $this->employe($b);
        $this->actingAs($awa)->post('/avances-salaire', ['employe_id' => $awa->id, 'montant' => '10 000', 'mode' => 'especes'])->assertForbidden();

        // Un employé d'une autre boutique ne peut pas recevoir d'avance ici
        [$autre, $adminAutre] = $this->creerBoutique('Autre', 'autre@test.gn');
        $this->flushSession();
        $this->actingAs($adminAutre->fresh())->post('/avances-salaire', ['employe_id' => $awa->id, 'montant' => '10 000', 'mode' => 'especes'])
            ->assertSessionHasErrors('employe_id');
        $this->flushSession();
        $this->actingAs($admin->fresh())->post('/avances-salaire', ['employe_id' => $awa->id, 'montant' => '10 000', 'mode' => 'especes'])->assertSessionHas('succes');
        $a = $this->dans($b, fn () => AvanceSalaire::sole());
        $this->flushSession();
        $this->actingAs($adminAutre->fresh())->get("/avances-salaire/{$a->id}/bon")->assertNotFound();
        $this->delete("/avances-salaire/{$a->id}")->assertNotFound();
    }
}
