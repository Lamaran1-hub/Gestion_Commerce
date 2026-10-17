<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Devis;
use App\Models\Fournisseur;
use App\Models\NumeroSerie;
use App\Models\Produit;
use App\Models\Vente;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Recherche globale (Ctrl+K ou « / ») : produits, clients, ventes, devis, fournisseurs et numéros de série
 * de la boutique, selon les droits de l'utilisateur. Les pages du menu sont cherchées dans le navigateur.
 */
class RechercheController extends Controller
{
    private const PAR_GROUPE = 5;

    public function __invoke(Request $request): JsonResponse
    {
        $q = trim(mb_substr((string) $request->query('q', ''), 0, 60));
        // Sans boutique courante (propriétaire de la plateforme), rien : les données ne sont cherchées que dans une boutique
        if (mb_strlen($q) < 2 || ! app(\App\Support\BoutiqueCourante::class)->id()) {
            return response()->json(['groupes' => []]);
        }
        $user = $request->user();
        $like = '%'.$q.'%';
        $chiffres = preg_replace('/\D/', '', $q);
        // Téléphone tapé sans espaces (628334455) alors qu'il est enregistré « +224 628 33 44 55 »
        $telephone = strlen($chiffres) >= 4 && strlen($chiffres) >= mb_strlen(preg_replace('/[\s+.-]/', '', $q)) ? '%'.$chiffres.'%' : null;
        $groupes = [];

        if ($user->aPermission('produits.voir')) {
            $groupes[] = ['titre' => 'Produits', 'icone' => 'box-seam', 'resultats' => Produit::where(fn ($s) => $s->where('designation', 'like', $like)->orWhere('code_barre', $q))
                ->orderByDesc('actif')->orderBy('designation')->limit(self::PAR_GROUPE)->get()
                ->map(fn (Produit $p) => ['libelle' => $p->designation, 'url' => route('produits.show', $p),
                    'detail' => gnf($p->prix_vente).' · stock '.qte($p->stock).' '.$p->unite.($p->actif ? '' : ' · désactivé')])];
        }
        if ($user->aPermission('clients.voir')) {
            $mots = array_filter(preg_split('/\s+/', $q));
            $groupes[] = ['titre' => 'Clients', 'icone' => 'person', 'resultats' => Client::where(function ($s) use ($mots, $like, $q, $telephone) {
                // Chaque mot dans le nom ou le prénom (« Mariama Bah » comme « Bah Mariama »)
                $s->where(function ($n) use ($mots) {
                    foreach ($mots as $m) {
                        $l = '%'.$m.'%';
                        $n->where(fn ($x) => $x->where('nom', 'like', $l)->orWhere('prenom', 'like', $l));
                    }
                })->orWhere('telephone', 'like', $like)->orWhere('code', $q);
                if ($telephone) {
                    $s->orWhereRaw("REPLACE(REPLACE(telephone, ' ', ''), '-', '') like ?", [$telephone]);
                }
            })->orderBy('nom')->limit(self::PAR_GROUPE)->get()
                ->map(fn (Client $c) => ['libelle' => $c->nomComplet(), 'url' => route('clients.show', $c),
                    'detail' => collect([$c->code, $c->telephone])->filter()->implode(' · ')])];
        }
        if ($user->aPermission('ventes.voir')) {
            $groupes[] = ['titre' => 'Ventes', 'icone' => 'receipt', 'resultats' => Vente::with('client')->where('numero', 'like', $like)
                ->latest('id')->limit(self::PAR_GROUPE)->get()
                ->map(fn (Vente $v) => ['libelle' => $v->numero, 'url' => route('ventes.show', $v),
                    'detail' => $v->date_vente->format('d/m/Y').' · '.($v->client?->nomComplet() ?? 'Client comptoir').' · '.gnf($v->total_ttc).($v->statut === 'annulee' ? ' · annulée' : '')])];
            $groupes[] = ['titre' => 'Devis et commandes en ligne', 'icone' => 'file-earmark-text', 'resultats' => Devis::with('client')
                ->where(fn ($s) => $s->where('numero', 'like', $like)->orWhere('client_nom', 'like', $like))
                ->latest('id')->limit(self::PAR_GROUPE)->get()
                ->map(fn (Devis $d) => ['libelle' => $d->numero, 'url' => route('devis.show', $d),
                    'detail' => $d->date_devis->format('d/m/Y').' · '.$d->nomClient().' · '.gnf($d->total_ttc)])];
            if (strlen($q) >= 4) {
                $groupes[] = ['titre' => 'Numéros de série (IMEI)', 'icone' => 'upc-scan', 'resultats' => NumeroSerie::with(['produit', 'vente'])->where('numero', 'like', $like)
                    ->latest('id')->limit(self::PAR_GROUPE)->get()
                    ->map(fn (NumeroSerie $n) => ['libelle' => $n->numero, 'url' => route('garanties.index', ['q' => $n->numero]),
                        'detail' => ($n->produit?->designation ?? 'Produit supprimé').($n->vente ? ' · vendu ('.$n->vente->numero.')' : '')])];
            }
        }
        if ($user->aPermission('fournisseurs.gerer')) {
            $groupes[] = ['titre' => 'Fournisseurs', 'icone' => 'building', 'resultats' => Fournisseur::where(function ($s) use ($like, $telephone) {
                $s->where('nom', 'like', $like)->orWhere('contact', 'like', $like)->orWhere('telephone', 'like', $like);
                if ($telephone) {
                    $s->orWhereRaw("REPLACE(REPLACE(telephone, ' ', ''), '-', '') like ?", [$telephone]);
                }
            })->orderBy('nom')->limit(self::PAR_GROUPE)->get()
                ->map(fn (Fournisseur $f) => ['libelle' => $f->nom, 'url' => route('fournisseurs.edit', $f), 'detail' => collect([$f->contact, $f->telephone])->filter()->implode(' · ')])];
        }

        return response()->json(['groupes' => array_values(array_filter($groupes, fn ($g) => count($g['resultats']) > 0))]);
    }
}
