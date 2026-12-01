<?php

namespace Tests\Feature;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Bloc 6 de docs/PROMPT_FINALISATION.md — messagerie d'équipe. */
class MessagerieTest extends TestCase
{
    public function test_canal_de_boutique_cree_a_la_premiere_visite_et_message_texte(): void
    {
        [$b, $admin] = $this->creerBoutique();

        $this->actingAs($admin)->get('/messagerie')->assertOk()->assertSee($b->nom);
        $canal = \App\Models\Conversation::where('type', 'boutique')->where('boutique_id', $b->id)->firstOrFail();

        $this->actingAs($admin)->postJson("/messagerie/{$canal->id}/messages", ['corps' => 'Bonjour équipe'])
            ->assertOk()->assertJsonFragment(['corps' => 'Bonjour équipe']);
        $this->assertSame(1, \App\Models\MessageEquipe::where('conversation_id', $canal->id)->count());
    }

    public function test_message_direct_entre_deux_employes_de_la_meme_boutique(): void
    {
        [$b, $admin] = $this->creerBoutique();
        $role = $this->dans($b, fn () => \App\Models\Role::create(['nom' => 'Vendeuse Test', 'permissions' => ['ventes.voir']]));
        $vendeuse = $this->dans($b, fn () => \App\Models\User::create(['boutique_id' => $b->id, 'role_id' => $role->id,
            'prenom' => 'Awa', 'nom' => 'Vendeuse', 'email' => 'awa@test.gn', 'password' => 'secret123', 'actif' => true]));

        $this->actingAs($admin)->post("/messagerie/direct/{$vendeuse->id}")->assertRedirect();
        $c = \App\Models\Conversation::where('type', 'direct')->firstOrFail();
        $this->assertTrue($c->participants()->where('user_id', $admin->id)->exists());
        $this->assertTrue($c->participants()->where('user_id', $vendeuse->id)->exists());

        $this->actingAs($admin)->postJson("/messagerie/{$c->id}/messages", ['corps' => 'Tu peux ouvrir la caisse ?'])->assertOk();
        // La même conversation est retrouvée (pas de doublon) si on redemande un direct avec la même personne
        $this->actingAs($vendeuse)->post("/messagerie/direct/{$admin->id}")->assertRedirect(route('messagerie.show', $c));
    }

    public function test_employe_dune_autre_entreprise_ne_peut_ni_lire_ni_telecharger(): void
    {
        Storage::fake('local');
        [$b1, $admin1] = $this->creerBoutique('Boutique Un', 'admin1@test.gn');
        [$b2, $admin2] = $this->creerBoutique('Boutique Deux', 'admin2@test.gn');
        $this->actingAs($admin1)->get('/messagerie');
        $canal1 = \App\Models\Conversation::where('boutique_id', $b1->id)->firstOrFail();

        // Un employé d'une autre entreprise ne peut pas écrire dans le canal de la boutique 1
        $this->actingAs($admin2)->postJson("/messagerie/{$canal1->id}/messages", ['corps' => 'Intrusion'])->assertNotFound();
        $this->actingAs($admin2)->get("/messagerie/{$canal1->id}")->assertNotFound();

        $m = $this->actingAs($admin1)->postJson("/messagerie/{$canal1->id}/messages", [
            'photo' => UploadedFile::fake()->image('photo.jpg', 2000, 1200),
        ])->json();
        $this->actingAs($admin2)->get($m['piece'])->assertNotFound();
        $this->actingAs($admin1)->get($m['piece'])->assertOk();
    }

    public function test_impossible_de_creer_un_direct_hors_de_lentreprise(): void
    {
        [$b1, $admin1] = $this->creerBoutique('Boutique Un', 'admin1@test.gn');
        [$b2, $admin2] = $this->creerBoutique('Boutique Deux', 'admin2@test.gn');

        $this->actingAs($admin1)->post("/messagerie/direct/{$admin2->id}")->assertSessionHas('erreur');
    }

    public function test_photo_est_compressee(): void
    {
        Storage::fake('local');
        [$b, $admin] = $this->creerBoutique();
        $this->actingAs($admin)->get('/messagerie');
        $canal = \App\Models\Conversation::where('boutique_id', $b->id)->firstOrFail();

        $grande = UploadedFile::fake()->image('grande.jpg', 3000, 2000);
        $m = $this->actingAs($admin)->postJson("/messagerie/{$canal->id}/messages", ['photo' => $grande])->json();
        $message = \App\Models\MessageEquipe::findOrFail($m['id']);
        [$largeur, $hauteur] = getimagesize(Storage::disk('local')->path($message->fichier));
        $this->assertLessThanOrEqual(1600, max($largeur, $hauteur));
    }

    public function test_compteur_de_non_lus(): void
    {
        [$b, $admin] = $this->creerBoutique();
        $role = $this->dans($b, fn () => \App\Models\Role::create(['nom' => 'Vendeur Test', 'permissions' => ['ventes.voir']]));
        $vendeur = $this->dans($b, fn () => \App\Models\User::create(['boutique_id' => $b->id, 'role_id' => $role->id,
            'prenom' => 'Ibrahima', 'nom' => 'Vendeur', 'email' => 'ibrahima@test.gn', 'password' => 'secret123', 'actif' => true]));
        $this->actingAs($admin)->get('/messagerie');
        $canal = \App\Models\Conversation::where('boutique_id', $b->id)->firstOrFail();
        $this->actingAs($admin)->postJson("/messagerie/{$canal->id}/messages", ['corps' => 'Un message']);

        $this->assertSame(1, app(\App\Services\MessagerieService::class)->nonLus($vendeur));
        $this->actingAs($vendeur)->get("/messagerie/{$canal->id}");
        $this->assertSame(0, app(\App\Services\MessagerieService::class)->nonLus($vendeur));
    }
}
