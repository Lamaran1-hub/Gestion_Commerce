<?php

namespace App\Http\Controllers;

use App\Models\Boutique;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;

/**
 * Sitemap XML pour le référencement (SEO) de gnlogiciels.com : pages fixes du site + vitrines publiées
 * des boutiques clientes. Généré depuis la base de données — jamais un fichier à déployer, jamais oublié
 * à jour (une boutique qui publie sa vitrine y apparaît à la régénération suivante, sans rien faire).
 */
class SitemapController extends Controller
{
    /** Pages fixes du site (hors vitrines, générées à part ci-dessous). */
    private const PAGES = [
        ['route' => 'accueil', 'priorite' => '1.0'],
        ['route' => 'inscription', 'priorite' => '0.9'],
        ['route' => 'legal.mentions', 'priorite' => '0.3'],
        ['route' => 'legal.conditions', 'priorite' => '0.3'],
        ['route' => 'legal.confidentialite', 'priorite' => '0.3'],
    ];

    public function index()
    {
        $xml = Cache::remember('sitemap.xml', now()->addHours(12), fn () => $this->generer());

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    private function generer(): string
    {
        $urls = [];
        foreach (self::PAGES as $page) {
            if (Route::has($page['route'])) {
                $urls[] = ['loc' => route($page['route']), 'lastmod' => now(), 'priorite' => $page['priorite']];
            }
        }
        // Vitrines publiées : mêmes conditions que VitrineController::boutique() (sinon la page listée renverrait 404)
        foreach (Boutique::where('vitrine_active', true)->get() as $b) {
            if ($b->estActive() && $b->aFonction('vitrine')) {
                $urls[] = ['loc' => route('vitrine.index', $b->slug), 'lastmod' => $b->updated_at, 'priorite' => '0.6'];
            }
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
        foreach ($urls as $u) {
            $xml .= '  <url><loc>'.e($u['loc']).'</loc><lastmod>'.optional($u['lastmod'])->toAtomString()
                .'</lastmod><priority>'.$u['priorite']."</priority></url>\n";
        }

        return $xml.'</urlset>';
    }
}
