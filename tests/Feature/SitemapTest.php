<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** Référencement (SEO) : sitemap.xml et balises noindex sur les pages privées. */
class SitemapTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    public function test_contient_les_pages_fixes(): void
    {
        $reponse = $this->get('/sitemap.xml')->assertOk();
        $reponse->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
        $reponse->assertSee(route('accueil'), false);
        $reponse->assertSee(route('inscription'), false);
        $reponse->assertSee(route('legal.mentions'), false);
    }

    public function test_contient_une_vitrine_publiee_mais_pas_une_fermee(): void
    {
        [$publiee] = $this->creerBoutique('Boutique Publiée', 'a@test.gn');
        $publiee->update(['vitrine_active' => true]);
        [$fermee] = $this->creerBoutique('Boutique Fermée', 'b@test.gn');
        $fermee->update(['vitrine_active' => false]);

        $reponse = $this->get('/sitemap.xml')->assertOk();
        $reponse->assertSee(route('vitrine.index', $publiee->slug), false);
        $reponse->assertDontSee(route('vitrine.index', $fermee->slug), false);
    }

    public function test_page_privee_marquee_noindex(): void
    {
        [, $admin] = $this->creerBoutique();

        $this->actingAs($admin)->get('/tableau-de-bord')
            ->assertOk()->assertSee('name="robots" content="noindex, nofollow"', false);
    }

    public function test_accueil_pas_marquee_noindex(): void
    {
        $this->get('/')->assertOk()->assertDontSee('name="robots"', false);
    }
}
