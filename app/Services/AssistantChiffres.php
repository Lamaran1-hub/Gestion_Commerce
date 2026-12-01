<?php

namespace App\Services;

use App\Models\Client;
use App\Models\LigneVente;
use App\Models\User;
use App\Models\Vente;
use Illuminate\Support\Facades\DB;

/**
 * Assistant chiffres, étape 1 (Bloc 7 de docs/PROMPT_FINALISATION.md) : questions préparées, chacune
 * une fonction de service en lecture seule qui affiche son calcul (période, filtres, total). Aucune
 * requête SQL libre ; cloisonné sur la boutique courante comme le reste de l'application. Les réponses
 * liées au bénéfice vérifient elles-mêmes le droit « voir prix d'achat et marges ».
 */
class AssistantChiffres
{
    public const QUESTIONS = [
        'ca_du_mois' => "Chiffre d'affaires du mois",
        'benefice_par_categorie' => 'Bénéfice par catégorie ce mois-ci',
        'meilleur_vendeur' => 'Meilleur vendeur du mois',
        'produit_plus_rentable' => 'Produit le plus rentable ce mois-ci',
        'clients_retard_30_jours' => 'Clients qui doivent depuis plus de 30 jours',
    ];

    public function repondre(string $question, bool $peutVoirBenefice): array
    {
        return match ($question) {
            'ca_du_mois' => $this->caDuMois(),
            'benefice_par_categorie' => $this->beneficeParCategorie($peutVoirBenefice),
            'meilleur_vendeur' => $this->meilleurVendeur(),
            'produit_plus_rentable' => $this->produitPlusRentable($peutVoirBenefice),
            'clients_retard_30_jours' => $this->clientsRetard30Jours(),
            default => throw new \InvalidArgumentException("Question inconnue : {$question}"),
        };
    }

    public function caDuMois(): array
    {
        $debut = now()->startOfMonth();
        $fin = now()->endOfDay();
        $total = (int) Vente::validees()->whereBetween('date_vente', [$debut, $fin])->sum('total_ttc');

        return ['titre' => self::QUESTIONS['ca_du_mois'], 'periode' => "Du {$debut->format('d/m/Y')} au {$fin->format('d/m/Y')}",
            'filtres' => 'Ventes validées de cette boutique', 'reponse' => gnf($total), 'detail' => []];
    }

    public function beneficeParCategorie(bool $peutVoirBenefice): array
    {
        if (! $peutVoirBenefice) {
            return $this->refusBenefice(self::QUESTIONS['benefice_par_categorie']);
        }
        $debut = now()->startOfMonth();
        $fin = now()->endOfDay();
        $lignes = LigneVente::join('ventes', 'ventes.id', '=', 'lignes_vente.vente_id')
            ->leftJoin('produits', 'produits.id', '=', 'lignes_vente.produit_id')
            ->leftJoin('categories', 'categories.id', '=', 'produits.categorie_id')
            ->where('ventes.boutique_id', boutique()->id)->where('ventes.statut', 'validee')->whereBetween('ventes.date_vente', [$debut, $fin])
            ->groupBy('categories.nom')
            ->select(DB::raw("COALESCE(categories.nom, 'Sans catégorie') as categorie"),
                DB::raw('SUM('.\App\Support\Tva::sqlHt('lignes_vente.total').' - lignes_vente.prix_achat * lignes_vente.quantite) as marge'))
            ->orderByDesc('marge')->get();
        $total = (int) $lignes->sum('marge');

        return ['titre' => self::QUESTIONS['benefice_par_categorie'], 'periode' => "Du {$debut->format('d/m/Y')} au {$fin->format('d/m/Y')}",
            'filtres' => 'Ventes validées de cette boutique, marge = prix de vente hors taxe − prix d\'achat', 'reponse' => gnf($total),
            'detail' => $lignes->map(fn ($l) => ['libelle' => $l->categorie, 'valeur' => gnf((int) $l->marge)])->all()];
    }

    public function meilleurVendeur(): array
    {
        $debut = now()->startOfMonth();
        $fin = now()->endOfDay();
        $parVendeur = Vente::validees()->whereBetween('date_vente', [$debut, $fin])->whereNotNull('user_id')
            ->select('user_id', DB::raw('SUM(total_ttc) as ca'), DB::raw('COUNT(*) as nb'))->groupBy('user_id')->orderByDesc('ca')->get();
        $meilleur = $parVendeur->first();
        $nom = $meilleur ? (User::find($meilleur->user_id)?->nomComplet() ?? '—') : null;

        return ['titre' => self::QUESTIONS['meilleur_vendeur'], 'periode' => "Du {$debut->format('d/m/Y')} au {$fin->format('d/m/Y')}",
            'filtres' => 'Ventes validées de cette boutique, classées par chiffre d\'affaires',
            'reponse' => $meilleur ? "{$nom} — ".gnf((int) $meilleur->ca).' ('.(int) $meilleur->nb.' vente(s))' : 'Aucune vente ce mois-ci',
            'detail' => $parVendeur->take(5)->map(fn ($v) => ['libelle' => User::find($v->user_id)?->nomComplet() ?? '—', 'valeur' => gnf((int) $v->ca)])->all()];
    }

    public function produitPlusRentable(bool $peutVoirBenefice): array
    {
        if (! $peutVoirBenefice) {
            return $this->refusBenefice(self::QUESTIONS['produit_plus_rentable']);
        }
        $debut = now()->startOfMonth();
        $fin = now()->endOfDay();
        $lignes = LigneVente::join('ventes', 'ventes.id', '=', 'lignes_vente.vente_id')
            ->where('ventes.boutique_id', boutique()->id)->where('ventes.statut', 'validee')->whereBetween('ventes.date_vente', [$debut, $fin])
            ->groupBy('lignes_vente.designation')
            ->select('lignes_vente.designation', DB::raw('SUM('.\App\Support\Tva::sqlHt('lignes_vente.prix_unitaire * lignes_vente.quantite').' - lignes_vente.prix_achat * lignes_vente.quantite) as marge'))
            ->orderByDesc('marge')->get();
        $meilleur = $lignes->first();

        return ['titre' => self::QUESTIONS['produit_plus_rentable'], 'periode' => "Du {$debut->format('d/m/Y')} au {$fin->format('d/m/Y')}",
            'filtres' => 'Ventes validées de cette boutique, marge = prix de vente hors taxe − prix d\'achat',
            'reponse' => $meilleur ? "{$meilleur->designation} — ".gnf((int) $meilleur->marge) : 'Aucune vente ce mois-ci',
            'detail' => $lignes->take(5)->map(fn ($l) => ['libelle' => $l->designation, 'valeur' => gnf((int) $l->marge)])->all()];
    }

    public function clientsRetard30Jours(): array
    {
        $limite = now()->subDays(30)->startOfDay();
        $dettes = Vente::avecReste()->whereNotNull('client_id')
            ->select('client_id', DB::raw('SUM(total_ttc - montant_paye) as du'), DB::raw('MIN(date_vente) as plus_ancienne'))
            ->groupBy('client_id')->havingRaw('MIN(date_vente) <= ?', [$limite])->orderByDesc('du')->get();
        $clients = Client::whereIn('id', $dettes->pluck('client_id'))->get()->keyBy('id');

        return ['titre' => self::QUESTIONS['clients_retard_30_jours'], 'periode' => 'Situation au '.now()->format('d/m/Y'),
            'filtres' => 'Clients dont la plus ancienne vente non soldée date d\'il y a plus de 30 jours',
            'reponse' => $dettes->count().' client(s), '.gnf((int) $dettes->sum('du')).' au total',
            'detail' => $dettes->map(fn ($d) => ['libelle' => $clients[$d->client_id]?->nomComplet() ?? '—',
                'valeur' => gnf((int) $d->du).' (depuis le '.\Carbon\Carbon::parse($d->plus_ancienne)->format('d/m/Y').')'])->all()];
    }

    private function refusBenefice(string $titre): array
    {
        return ['titre' => $titre, 'periode' => null, 'filtres' => null,
            'reponse' => 'Vous n\'avez pas le droit de voir les prix d\'achat et les marges.', 'detail' => []];
    }
}
