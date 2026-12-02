<?php

namespace App\Http\Controllers;

use App\Exceptions\OperationRefusee;
use App\Models\Categorie;
use App\Models\Fournisseur;
use App\Models\JournalActivite;
use App\Models\Produit;
use App\Services\StockService;
use App\Support\Marges;
use App\Support\Tableau;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class ProduitController extends Controller
{
    /** Colonnes de tri autorisées (liste blanche : jamais de colonne libre dans orderBy). */
    private const COLONNES_TRI = [
        'ref' => 'produits.id', 'designation' => 'produits.designation', 'code_barre' => 'produits.code_barre',
        'categorie' => 'categories.nom', 'prix_achat' => 'produits.prix_achat', 'prix_vente' => 'produits.prix_vente',
        'seuil_alerte' => 'produits.seuil_alerte', 'stock' => 'produits.stock',
    ];

    private const PAR_PAGE = [10, 20, 50, 100];

    /** Colonnes facultatives, affichées ou non selon la préférence de l'utilisateur. Toujours visibles sinon : réf./désignation, prix de vente, stock, état vente, actions. */
    public const COLONNES_OPTIONNELLES = [
        'code_barre' => 'Code-barre', 'categorie' => 'Catégorie', 'prix_achat' => "Prix d'achat", 'seuil_alerte' => "Seuil d'alerte", 'achat_actif' => 'État (achat)',
    ];

    public function index(Request $request)
    {
        $voirAchat = auth()->user()->aPermission('produits.prix_achat');
        [$colonnesOptionnelles, $colonnesVisibles, $parPage] = $this->preferencesAffichage($voirAchat);
        [$colonneTri, $direction] = $this->tri($request);

        $produits = $this->filtrer($request)->with(['categorie', 'fournisseur'])
            ->when($colonneTri === 'categories.nom', fn ($q) => $q->leftJoin('categories', 'categories.id', '=', 'produits.categorie_id')->select('produits.*'))
            ->orderBy($colonneTri, $direction)
            ->when($colonneTri !== 'produits.designation', fn ($q) => $q->orderBy('produits.designation'))
            ->paginate($parPage)->withQueryString();

        return view('produits.index', [
            'produits' => $produits,
            'categories' => Categorie::orderBy('nom')->get(),
            'valeurStock' => (int) Produit::stockables()->where('stock', '>', 0)->sum(DB::raw('stock * prix_achat')),
            'nbKits' => Produit::where('actif', true)->where('est_kit', true)->count(),
            'nbAlertes' => Produit::where('actif', true)->enAlerte()->count(),
            'nbMargesFaibles' => $voirAchat ? Marges::scopeFaibles(Produit::where('actif', true))->count() : 0,
            'voirAchat' => $voirAchat,
            'parPage' => $parPage,
            'parPageOptions' => self::PAR_PAGE,
            'colonnesVisibles' => $colonnesVisibles,
            'colonnesOptionnelles' => $colonnesOptionnelles,
            'triCourant' => $request->get('tri', 'designation'),
            'direction' => $direction,
            'stockReseau' => $this->stockAutresBoutiques($produits->getCollection()),
        ]);
    }

    /** Lignes par page et colonnes affichées : préférence enregistrée par l'utilisateur, sinon des valeurs par défaut raisonnables. */
    private function preferencesAffichage(bool $voirAchat): array
    {
        $prefs = auth()->user()->preference('produits', []);
        $parPage = in_array((int) ($prefs['par_page'] ?? 0), self::PAR_PAGE, true) ? (int) $prefs['par_page'] : 25;
        $colonnesOptionnelles = $voirAchat ? self::COLONNES_OPTIONNELLES : Arr::except(self::COLONNES_OPTIONNELLES, ['prix_achat']);
        $defaut = array_diff(array_keys($colonnesOptionnelles), ['seuil_alerte', 'achat_actif']);
        $colonnesVisibles = array_values(array_intersect($prefs['colonnes'] ?? $defaut, array_keys($colonnesOptionnelles)));

        return [$colonnesOptionnelles, $colonnesVisibles, $parPage];
    }

    /** Mémorise les lignes par page et les colonnes affichées (préférence en base, par utilisateur). */
    public function preferences(Request $request)
    {
        $d = $request->validate([
            'par_page' => ['required', 'integer', Rule::in(self::PAR_PAGE)],
            'colonnes' => ['nullable', 'array'],
            'colonnes.*' => [Rule::in(array_keys(self::COLONNES_OPTIONNELLES))],
        ]);
        auth()->user()->definirPreference('produits', ['par_page' => (int) $d['par_page'], 'colonnes' => $d['colonnes'] ?? []]);

        return back()->with('succes', 'Affichage mémorisé.');
    }

    private function tri(Request $request): array
    {
        $colonne = self::COLONNES_TRI[$request->get('tri')] ?? 'produits.designation';
        $direction = $request->get('dir') === 'desc' ? 'desc' : 'asc';

        return [$colonne, $direction];
    }

    /**
     * Actions groupées depuis la liste des produits (sélection multiple). Un identifiant qui n'appartient pas
     * à la boutique courante est écarté par le scope global de Produit : s'il manque à l'arrivée, on refuse (404)
     * plutôt que d'appliquer l'action partiellement sans le dire.
     */
    public function actionsGroupees(Request $request)
    {
        $d = $request->validate([
            'produits' => ['required', 'array', 'min:1'],
            'produits.*' => ['integer'],
            'action' => ['required', Rule::in(['vente', 'hors_vente', 'categorie', 'prix', 'archiver'])],
            'categorie_id' => ['nullable', Rule::exists('categories', 'id')->where('boutique_id', boutique()->id)],
            'pourcentage' => ['nullable', 'numeric', 'min:-90', 'max:500'],
        ]);
        $idsDemandes = array_unique($d['produits']);
        $produits = Produit::whereIn('id', $idsDemandes)->get();
        if ($produits->count() !== count($idsDemandes)) {
            abort(404);
        }

        $resume = DB::transaction(fn () => $this->appliquerActionGroupee($d, $produits));
        JournalActivite::noter('produit', $resume);

        return back()->with('succes', $resume);
    }

    private function appliquerActionGroupee(array $d, \Illuminate\Support\Collection $produits): string
    {
        $ids = $produits->pluck('id');
        switch ($d['action']) {
            case 'vente':
            case 'hors_vente':
                Produit::whereIn('id', $ids)->update(['actif' => $d['action'] === 'vente']);

                return ($d['action'] === 'vente' ? 'Mise en vente' : 'Mise hors vente').' de '.$produits->count().' produit(s)';

            case 'categorie':
                if (empty($d['categorie_id'])) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['categorie_id' => 'Choisissez une catégorie.']);
                }
                Produit::whereIn('id', $ids)->update(['categorie_id' => $d['categorie_id']]);

                return 'Catégorie changée pour '.$produits->count().' produit(s)';

            case 'prix':
                if (! $d['pourcentage']) {
                    throw \Illuminate\Validation\ValidationException::withMessages(['pourcentage' => 'Indiquez un pourcentage.']);
                }
                $n = 0;
                \App\Models\HistoriquePrix::depuis('Action groupée : '.($d['pourcentage'] > 0 ? '+' : '').$d['pourcentage'].' %', function () use ($produits, $d, &$n) {
                    foreach ($produits as $p) {
                        if ($p->est_kit) {
                            continue;
                        }
                        $nouveau = max(0, (int) round($p->prix_vente * (1 + $d['pourcentage'] / 100)));
                        if (! boutique()->vente_a_perte && $p->prix_achat > 0 && $nouveau < $p->prix_achat) {
                            continue;
                        }
                        $p->update(['prix_vente' => $nouveau]);
                        $n++;
                    }
                });

                return 'Prix de vente ajusté de '.$d['pourcentage'].' % sur '.$n.' produit(s)'
                    .($n < $produits->count() ? ' ('.($produits->count() - $n).' ignoré(s) : kit, ou tomberait sous le prix d\'achat)' : '');

            default: // archiver
                $n = $ignores = 0;
                foreach ($produits as $p) {
                    if (app(\App\Services\Kits::class)->kitsContenant($p)->isNotEmpty() || ($p->stock > 0 && ! $p->est_kit)) {
                        $ignores++;
                        continue;
                    }
                    $p->delete();
                    $n++;
                }

                return $n.' produit(s) archivé(s)'.($ignores ? ', '.$ignores.' ignoré(s) (stock restant ou dans un kit)' : '');
        }
    }

    /**
     * Stock des autres boutiques du réseau pour les produits de la page courante (rapprochement par code-barres,
     * ou désignation sans code-barres), visible seulement pour un gérant de plusieurs boutiques — une seule requête.
     *
     * @return array<int,string> clé = id du produit affiché
     */
    private function stockAutresBoutiques(\Illuminate\Support\Collection $produits): array
    {
        $utilisateur = auth()->user();
        $reseau = $utilisateur->estAdministrateurBoutique() ? $utilisateur->boutique?->reseau() : null;
        if (! $reseau || $reseau->count() < 2 || $produits->isEmpty()) {
            return [];
        }
        $autresIds = $reseau->pluck('id')->reject(fn ($id) => $id === boutique()->id)->values();
        $codes = $produits->pluck('code_barre')->filter()->unique()->values();
        $designations = $produits->whereNull('code_barre')->pluck('designation')->unique()->values();
        if ($codes->isEmpty() && $designations->isEmpty()) {
            return [];
        }
        $correspondances = Produit::withoutGlobalScope('boutique')->whereIn('boutique_id', $autresIds)
            ->where(fn ($q) => $q->whereIn('code_barre', $codes)->when($designations->isNotEmpty(), fn ($q2) => $q2->orWhereIn('designation', $designations)))
            ->get(['boutique_id', 'code_barre', 'designation', 'stock']);
        if ($correspondances->isEmpty()) {
            return [];
        }
        $nomsBoutiques = $reseau->pluck('nom', 'id');

        $resultat = [];
        foreach ($produits as $p) {
            $cle = $p->code_barre ?: $p->designation;
            $correspondants = $correspondances->filter(fn ($c) => ($c->code_barre ?: $c->designation) === $cle);
            if ($correspondants->isNotEmpty()) {
                $resultat[$p->id] = $correspondants->map(fn ($c) => ($nomsBoutiques[$c->boutique_id] ?? '?').' : '.qte($c->stock))->implode(' · ');
            }
        }

        return $resultat;
    }

    public function export(Request $request, string $format)
    {
        $voirAchat = $request->user()->aPermission('produits.prix_achat');
        [$colonnesOptionnelles, $colonnesVisibles] = $this->preferencesAffichage($voirAchat);
        $lignes = $this->filtrer($request)->with(['categorie', 'fournisseur'])->orderBy('designation')->get()->map(fn (Produit $p) => [
            'ref' => $p->id,
            'designation' => $p->designation,
            'code' => $p->code_barre,
            'categorie' => $p->categorie?->nom,
            'fournisseur' => $p->fournisseur?->nom,
            'prix_achat' => $p->prix_achat,
            'prix_vente' => $p->prix_vente,
            'seuil_alerte' => $p->seuil_alerte,
            'stock' => $p->stock,
            'unite' => $p->unite,
            'etat_vente' => $p->actif ? 'En vente' : 'Hors vente',
            'etat_achat' => $p->achat_actif ? 'En achat' : 'Hors achat',
            'valeur' => $p->valeurStock(),
        ])->all();

        $colonnes = ['ref' => 'Réf.', 'designation' => 'Désignation'];
        if (in_array('code_barre', $colonnesVisibles, true)) {
            $colonnes['code'] = 'Code-barres';
        }
        if (in_array('categorie', $colonnesVisibles, true)) {
            $colonnes['categorie'] = 'Catégorie';
        }
        $colonnes['fournisseur'] = 'Fournisseur';
        if ($voirAchat && in_array('prix_achat', $colonnesVisibles, true)) {
            $colonnes['prix_achat'] = "Prix d'achat";
        }
        $colonnes['prix_vente'] = 'Prix de vente';
        if (in_array('seuil_alerte', $colonnesVisibles, true)) {
            $colonnes['seuil_alerte'] = "Seuil d'alerte";
        }
        $colonnes['stock'] = 'Stock';
        $colonnes['unite'] = 'Unité';
        $colonnes['etat_vente'] = 'État (vente)';
        if (in_array('achat_actif', $colonnesVisibles, true)) {
            $colonnes['etat_achat'] = 'État (achat)';
        }
        if ($voirAchat) {
            $colonnes['valeur'] = 'Valeur du stock';
        }

        return Tableau::telecharger($format, 'État du stock', $colonnes, $lignes, ['prix_achat', 'prix_vente', 'valeur'],
            totaux: $voirAchat ? ['valeur' => array_sum(array_column($lignes, 'valeur'))] : []);
    }

    public function create()
    {
        $this->verifierLimitePlan();

        return view('produits.form', $this->donneesFormulaire(new Produit(['unite' => 'pièce', 'actif' => true])));
    }

    public function store(Request $request, StockService $stock)
    {
        $this->verifierLimitePlan();
        $d = $this->valider($request);
        $d['image'] = $request->file('image')
            ? \App\Support\ImageOptimise::versWebp($request->file('image'), 'boutiques/'.boutique()->id.'/produits', 1000)
            : null;

        $produit = DB::transaction(function () use ($d, $stock) {
            $composants = $d['composants'] ?? null;
            unset($d['composants']);
            $produit = Produit::create($d);
            if ($produit->est_kit) {
                app(\App\Services\Kits::class)->composer($produit, $composants);
                \App\Services\Kits::noter($produit);
            } elseif (($d['stock_initial'] ?? 0) > 0) {
                $stock->mouvement($produit, 'stock_initial', (float) $d['stock_initial'], null, 'Stock initial');
            }

            return $produit;
        });
        JournalActivite::noter('produit', "Création du produit {$produit->designation}");

        return redirect()->route($request->boolean('continuer') ? 'produits.create' : 'produits.index')
            ->with('succes', "Produit « {$produit->designation} » ajouté.");
    }

    public function show(Produit $produit)
    {
        return view('produits.show', [
            'produit' => $produit->load(['categorie', 'fournisseur', 'composants.composant']),
            'dansKits' => app(\App\Services\Kits::class)->kitsContenant($produit),
            'mouvements' => $produit->mouvements()->with('auteur')->latest('id')->paginate(20),
            // Changements de prix ; le prix d'achat seulement pour ceux qui ont le droit de le voir
            'historiquePrix' => $produit->historiquePrix()->with('auteur')
                ->when(! auth()->user()->aPermission('produits.prix_achat'), fn ($q) => $q->where('champ', '!=', 'prix_achat'))->limit(15)->get(),
        ]);
    }

    public function edit(Produit $produit)
    {
        return view('produits.form', $this->donneesFormulaire($produit));
    }

    public function update(Request $request, Produit $produit)
    {
        $d = $this->valider($request, $produit);
        unset($d['stock_initial']);
        if ($request->hasFile('image')) {
            if ($produit->image) {
                Storage::disk('public')->delete($produit->image);
            }
            $d['image'] = \App\Support\ImageOptimise::versWebp($request->file('image'), 'boutiques/'.boutique()->id.'/produits', 1000);
        } else {
            unset($d['image']);
        }
        $composants = $d['composants'] ?? null;
        unset($d['composants']);
        DB::transaction(function () use ($produit, $d, $composants) {
            $etaitKit = $produit->est_kit;
            $produit->update($d);
            if ($produit->est_kit) {
                app(\App\Services\Kits::class)->composer($produit, $composants);
                \App\Services\Kits::noter($produit->fresh());
            } elseif ($etaitKit) {
                app(\App\Services\Kits::class)->defaire($produit);   // redevient un produit simple, à approvisionner
            }
        });

        return redirect()->route('produits.index')->with('succes', "Produit « {$produit->designation} » mis à jour.");
    }

    /** Ajustement rapide du prix de vente (après une hausse du prix d'achat). */
    public function prixVente(Request $request, Produit $produit)
    {
        $request->merge(['prix_vente' => montant_saisi($request->prix_vente)]);
        $prix = (int) $request->validate(['prix_vente' => ['required', 'integer', 'min:1']])['prix_vente'];
        if (! boutique()->vente_a_perte && $produit->prix_achat > 0 && $prix < $produit->prix_achat) {
            return back()->with('erreur', "« {$produit->designation} » : ".gnf($prix).' est sous le prix d\'achat ('.gnf($produit->prix_achat).').');
        }
        if ($produit->prix_gros && $prix <= $produit->prix_gros) {
            return back()->with('erreur', "« {$produit->designation} » : le prix de vente doit rester au-dessus du prix de gros (".gnf($produit->prix_gros).').');
        }
        $ancien = (int) $produit->prix_vente;
        \App\Models\HistoriquePrix::depuis('Ajustement de marge', fn () => $produit->update(['prix_vente' => $prix]));

        return back()->with('succes', "« {$produit->designation} » : ".gnf($ancien).' → '.gnf($prix)
            .' (marge '.number_format((float) \App\Support\Marges::taux($prix, (int) $produit->prix_achat), 1, ',', ' ').' %).'
            .($produit->aConditionnement() ? ' Pensez au prix du '.$produit->conditionnement.'.' : ''));
    }

    public function destroy(Produit $produit)
    {
        // Un produit qui entre dans un kit ne peut pas disparaître : le kit ne pourrait plus être formé
        $kits = app(\App\Services\Kits::class)->kitsContenant($produit);
        if ($kits->isNotEmpty()) {
            return back()->with('erreur', "« {$produit->designation} » entre dans le kit ".$kits->pluck('designation')->map(fn ($n) => "« {$n} »")->implode(', ')
                .' : retirez-le d\'abord de la composition, ou désactivez simplement le produit.');
        }
        // Un produit encore en rayon ne disparaît pas : le stock doit d'abord être justifié (inventaire). Un kit n'a pas de stock propre.
        if ($produit->stock > 0 && ! $produit->est_kit) {
            return back()->with('erreur', "« {$produit->designation} » a encore ".qte($produit->stock)." {$produit->unite} en stock. "
                .'Mettez le stock à zéro par un inventaire (avec le motif : perte, casse…) ou désactivez simplement le produit.');
        }
        $produit->delete(); // suppression douce : l'historique des ventes reste intact
        JournalActivite::noter('produit', "Suppression du produit {$produit->designation}");

        return redirect()->route('produits.index')->with('succes', "Produit « {$produit->designation} » supprimé.");
    }

    private function valider(Request $request, ?Produit $produit = null): array
    {
        $request->merge([
            'prix_achat' => montant_saisi($request->prix_achat),
            'prix_vente' => montant_saisi($request->prix_vente),
            'prix_gros' => $request->filled('prix_gros') ? montant_saisi($request->prix_gros) : null,
            'quantite_gros' => $request->filled('quantite_gros') ? $request->quantite_gros : null,
            'conditionnement' => trim((string) $request->conditionnement) ?: null,
            'qte_conditionnement' => $request->filled('qte_conditionnement') ? $request->qte_conditionnement : null,
            'prix_conditionnement' => $request->filled('prix_conditionnement') ? montant_saisi($request->prix_conditionnement) : null,
            'code_barre' => $request->code_barre ?: null,
        ]);

        $d = $request->validate([
            'designation' => ['required', 'string', 'max:150'],
            'code_barre' => ['nullable', 'string', 'max:60',
                Rule::unique('produits')->where('boutique_id', boutique()->id)->whereNull('deleted_at')->ignore($produit?->id)],
            'categorie_id' => ['nullable', Rule::exists('categories', 'id')->where('boutique_id', boutique()->id)],
            'fournisseur_id' => ['nullable', Rule::exists('fournisseurs', 'id')->where('boutique_id', boutique()->id)],
            'unite' => ['required', 'string', 'max:30'],
            'prix_achat' => ['required', 'integer', 'min:0'],
            'prix_vente' => ['required', 'integer', 'min:0'],
            // Le prix de gros est plus bas que le prix de détail ; sans quantité, il ne vaut que pour les clients grossistes
            'prix_gros' => ['nullable', 'integer', 'min:1', 'lt:prix_vente'],
            'quantite_gros' => ['nullable', 'numeric', 'gt:1'],
            // Conditionnement : un nom (carton, casier…) et le nombre d'unités qu'il contient
            'conditionnement' => ['nullable', 'string', 'max:30'],
            'qte_conditionnement' => ['nullable', 'required_with:conditionnement', 'numeric', 'gt:1'],
            'prix_conditionnement' => ['nullable', 'integer', 'min:1'],
            'seuil_alerte' => ['nullable', 'numeric', 'min:0'],
            'garantie_mois' => ['nullable', 'integer', 'min:1', 'max:120'],
            'emballage_id' => ['nullable', Rule::exists('emballages', 'id')->where('boutique_id', boutique()->id)],
            'stock_initial' => ['nullable', 'numeric', 'min:0'],
            'image' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:2048'],
        ]);
        // Kit : composition obligatoire ; son coût est celui de ses composants, il n'a ni stock propre ni conditionnement
        $d['est_kit'] = $request->boolean('est_kit');
        if ($d['est_kit']) {
            if ($produit && ! $produit->est_kit && $produit->stock > 0) {
                throw \Illuminate\Validation\ValidationException::withMessages(['est_kit' => "« {$produit->designation} » a encore ".qte($produit->stock)
                    ." {$produit->unite} en stock : un kit n'a pas de stock propre. Mettez d'abord son stock à zéro (inventaire), ou créez un nouveau produit pour le kit."]);
            }
            $request->validate([
                'composants' => ['required', 'array', 'min:1', 'max:'.\App\Services\Kits::MAX_COMPOSANTS],
                'composants.*.produit_id' => ['nullable', 'integer'],
                'composants.*.quantite' => ['nullable', 'numeric', 'min:0.01'],
            ], ['composants.required' => 'Ajoutez les produits qui composent le kit.']);
            $d['composants'] = [];
            foreach ($request->composants as $c) {
                if (! empty($c['produit_id']) && (float) ($c['quantite'] ?? 0) > 0) {
                    $d['composants'][(int) $c['produit_id']] = ($d['composants'][(int) $c['produit_id']] ?? 0) + (float) $c['quantite'];
                }
            }
            if (! $d['composants']) {
                throw \Illuminate\Validation\ValidationException::withMessages(['composants' => 'Ajoutez les produits qui composent le kit, avec leur quantité.']);
            }
            $composants = Produit::whereIn('id', array_keys($d['composants']))->get(['id', 'prix_achat']);
            $d['prix_achat'] = (int) round($composants->sum(fn ($p) => $p->prix_achat * $d['composants'][$p->id]));
            $d['conditionnement'] = $d['qte_conditionnement'] = $d['prix_conditionnement'] = null;
            $d['stock_initial'] = null;
        }
        if (! boutique()->vente_a_perte && $d['prix_achat'] > 0 && $d['prix_vente'] < $d['prix_achat']) {
            throw \Illuminate\Validation\ValidationException::withMessages(['prix_vente' => 'Le prix de vente ('.gnf($d['prix_vente'])
                .') est inférieur au prix d\'achat ('.gnf($d['prix_achat']).'). La vente à perte est désactivée dans les paramètres.']);
        }
        if (! boutique()->vente_a_perte && $d['prix_gros'] && $d['prix_achat'] > 0 && $d['prix_gros'] < $d['prix_achat']) {
            throw \Illuminate\Validation\ValidationException::withMessages(['prix_gros' => 'Le prix de gros ('.gnf($d['prix_gros'])
                .') est inférieur au prix d\'achat ('.gnf($d['prix_achat']).').']);
        }
        if (! $d['prix_gros']) {
            $d['quantite_gros'] = null;
        }
        if (! $d['conditionnement']) {
            $d['qte_conditionnement'] = $d['prix_conditionnement'] = null;
        } elseif ($d['prix_conditionnement']) {
            // Le carton ne peut pas coûter plus cher que ses unités vendues séparément, ni moins que son coût d'achat
            $auDetail = (int) round($d['prix_vente'] * $d['qte_conditionnement']);
            $cout = (int) round($d['prix_achat'] * $d['qte_conditionnement']);
            if ($d['prix_conditionnement'] > $auDetail) {
                throw \Illuminate\Validation\ValidationException::withMessages(['prix_conditionnement' => 'Le prix du '.$d['conditionnement']
                    .' ('.gnf($d['prix_conditionnement']).') dépasse le prix de ses unités au détail ('.gnf($auDetail).').']);
            }
            if (! boutique()->vente_a_perte && $cout > 0 && $d['prix_conditionnement'] < $cout) {
                throw \Illuminate\Validation\ValidationException::withMessages(['prix_conditionnement' => 'Le prix du '.$d['conditionnement']
                    .' ('.gnf($d['prix_conditionnement']).') est inférieur à son coût d\'achat ('.gnf($cout).').']);
            }
        }
        $d['seuil_alerte'] = $d['seuil_alerte'] ?? 0;
        $d['actif'] = $request->boolean('actif', true);
        $d['achat_actif'] = $request->boolean('achat_actif', true);
        // TVA du produit : taux normal de la boutique (null), exonéré (0) ou autre taux
        if ($request->has('regime_tva')) {
            $request->validate([
                'regime_tva' => ['required', 'in:normal,exonere,autre'],
                'taux_tva_autre' => ['nullable', 'required_if:regime_tva,autre', 'numeric', 'min:0', 'max:50'],
            ], ['taux_tva_autre.required_if' => 'Indiquez le taux de TVA de ce produit.']);
            $d['taux_tva'] = match ($request->regime_tva) {
                'exonere' => 0,
                'autre' => round((float) $request->taux_tva_autre, 2),
                default => null,
            };
        }
        $d['suivi_serie'] = ! $d['est_kit'] && $request->boolean('suivi_serie');
        if ($request->has('en_vitrine')) {
            $d['en_vitrine'] = $request->boolean('en_vitrine');
        }

        return $d;
    }

    private function donneesFormulaire(Produit $produit): array
    {
        return [
            'produit' => $produit,
            'categories' => Categorie::orderBy('nom')->get(),
            'fournisseurs' => Fournisseur::orderBy('nom')->get(),
            // Produits qui peuvent entrer dans un kit (pas un autre kit, pas un article suivi par numéro de série)
            'composables' => Produit::stockables()->where('suivi_serie', false)->when($produit->exists, fn ($q) => $q->whereKeyNot($produit->id))
                ->orderBy('designation')->get(['id', 'designation', 'unite', 'prix_achat', 'stock']),
            'composition' => $produit->exists ? $produit->composants()->get(['composant_id', 'quantite']) : collect(),
            'emballages' => \App\Models\Emballage::where('actif', true)->orWhere('id', $produit->emballage_id)->orderBy('nom')->get(),
        ];
    }

    private function verifierLimitePlan(): void
    {
        boutique()->verifierLimite('produits');
    }

    /**
     * Filtres par colonne, passés en query string (vue filtrée qui se met en favori). `etat` reste lu pour
     * les liens déjà en place ailleurs dans l'appli (tableau de bord : etat=alerte).
     */
    private function filtrer(Request $request)
    {
        $etatLegacy = $request->get('etat');
        $etatStock = $request->get('etat_stock') ?: match ($etatLegacy) { 'alerte' => 'bas', 'rupture' => 'rupture', default => null };
        $ref = $request->filled('ref') ? preg_replace('/\D/', '', $request->ref) : null;

        return Produit::query()
            ->recherche($request->q)
            ->when($ref, fn ($q) => $q->where('produits.id', 'like', "%{$ref}%"))
            ->when($request->filled('libelle'), fn ($q) => $q->where('designation', 'like', '%'.$request->libelle.'%'))
            ->when($request->filled('code'), fn ($q) => $q->where('code_barre', 'like', '%'.$request->code.'%'))
            ->when($request->categorie_id, fn ($q) => $q->where('categorie_id', $request->categorie_id))
            ->when($request->get('etat_vente') !== null && $request->get('etat_vente') !== '', fn ($q) => $q->where('actif', $request->get('etat_vente') === '1'))
            ->when($request->get('etat_achat') !== null && $request->get('etat_achat') !== '', fn ($q) => $q->where('achat_actif', $request->get('etat_achat') === '1'))
            ->when($etatStock === 'bas', fn ($q) => $q->enAlerte())
            ->when($etatStock === 'rupture', fn ($q) => $q->where('stock', '<=', 0))
            ->when($etatLegacy === 'inactif', fn ($q) => $q->where('actif', false))
            // Marge faible : réservé à qui voit les prix d'achat
            ->when(($request->boolean('marge') || $etatLegacy === 'marge') && auth()->user()->aPermission('produits.prix_achat'), fn ($q) => Marges::scopeFaibles($q));
    }
}
