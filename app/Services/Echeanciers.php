<?php

namespace App\Services;

use App\Exceptions\OperationRefusee;
use App\Models\EcheanceVente;
use App\Models\JournalActivite;
use App\Models\Vente;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Échéanciers de crédit (vente à tempérament).
 *
 * Règles :
 * - le reste à payer d'une vente à un client enregistré est découpé en 2 à 24 tranches (chaque semaine, toutes les deux semaines
 *   ou chaque mois) ; les tranches sont arrondies à 500 GNF, la dernière prend la différence ;
 * - l'échéancier couvre la fin de la dette : ce qui est payé ensuite (ou repris en retour) solde les tranches dans l'ordre ;
 * - l'échéance de la vente est toujours celle de la première tranche non soldée : retard, rappel et relance suivent la tranche ;
 * - reporter l'échéance déplace la tranche en cours, jamais au-delà de la suivante.
 */
class Echeanciers
{
    public const PERIODES = ['semaine' => 'Chaque semaine', 'quinzaine' => 'Toutes les deux semaines', 'mois' => 'Chaque mois'];

    public const MAX_TRANCHES = 24;

    public function etablir(Vente $vente, int $nombre, Carbon $premiere, string $periode): Collection
    {
        return DB::transaction(function () use ($vente, $nombre, $premiere, $periode) {
            $v = Vente::whereKey($vente->id)->lockForUpdate()->firstOrFail();
            $reste = $v->resteAPayer();
            if ($v->statut !== 'validee' || $reste <= 0) {
                throw new OperationRefusee('Cette vente est entièrement payée : pas d\'échéancier à établir.');
            }
            if (! $v->client_id) {
                throw new OperationRefusee('Un échéancier se fait pour un client enregistré : choisissez d\'abord le client de la vente.');
            }
            if ($nombre < 2 || $nombre > self::MAX_TRANCHES) {
                throw new OperationRefusee('Choisissez entre 2 et '.self::MAX_TRANCHES.' tranches.');
            }
            if (! isset(self::PERIODES[$periode])) {
                throw new OperationRefusee('Choisissez la fréquence des tranches.');
            }
            $premiere = $premiere->copy()->startOfDay();
            if ($premiere->lt(now()->startOfDay()) || $premiere->gt(now()->addYear())) {
                throw new OperationRefusee('La première tranche doit tomber entre aujourd\'hui et dans un an.');
            }
            $tranche = intdiv($reste, $nombre);
            $tranche = $tranche >= 500 ? intdiv($tranche, 500) * 500 : $tranche;
            if ($tranche <= 0) {
                throw new OperationRefusee('Le reste à payer ('.gnf($reste).') est trop petit pour '.$nombre.' tranches.');
            }

            EcheanceVente::where('vente_id', $v->id)->delete();
            $lignes = collect();
            for ($i = 0; $i < $nombre; $i++) {
                $date = match ($periode) {
                    'semaine' => $premiere->copy()->addWeeks($i),
                    'quinzaine' => $premiere->copy()->addWeeks(2 * $i),
                    default => $premiere->copy()->addMonthsNoOverflow($i),
                };
                $lignes->push(EcheanceVente::create(['vente_id' => $v->id, 'rang' => $i + 1, 'date' => $date,
                    'montant' => $i === $nombre - 1 ? $reste - $tranche * ($nombre - 1) : $tranche]));
            }
            $v->forceFill(['echeance' => $premiere])->saveQuietly();
            JournalActivite::noter('credit', "Échéancier de {$v->numero} : ".gnf($reste)." en {$nombre} tranches (".mb_strtolower(self::PERIODES[$periode])
                .', à partir du '.$premiere->format('d/m/Y').')');

            return $lignes;
        });
    }

    public function supprimer(Vente $vente): void
    {
        $n = EcheanceVente::where('vente_id', $vente->id)->delete();
        if ($n) {
            JournalActivite::noter('credit', "Échéancier de {$vente->numero} supprimé : une seule date de paiement");
        }
    }

    public function aUnEcheancier(Vente $vente): bool
    {
        return EcheanceVente::where('vente_id', $vente->id)->exists();
    }

    /**
     * Tranches avec ce qui en est payé, dans l'ordre. L'échéancier couvre la fin de la dette :
     * payé sur l'échéancier = total des tranches − reste à payer.
     *
     * @return Collection<int, array{rang:int, date:Carbon, montant:int, paye:int, reste:int, etat:string}>
     */
    public function tranches(Vente $vente): Collection
    {
        $lignes = EcheanceVente::where('vente_id', $vente->id)->orderBy('rang')->get();
        $total = (int) $lignes->sum('montant');
        $disponible = max(0, min($total, $total - $vente->resteAPayer()));
        $aujourdhui = now()->startOfDay();

        return $lignes->map(function (EcheanceVente $e) use (&$disponible, $aujourdhui) {
            $paye = min($e->montant, $disponible);
            $disponible -= $paye;
            $reste = $e->montant - $paye;

            return ['rang' => $e->rang, 'date' => $e->date, 'montant' => $e->montant, 'paye' => $paye, 'reste' => $reste,
                'etat' => match (true) {
                    $reste === 0 => 'payee',
                    $e->date->lt($aujourdhui) => 'en_retard',
                    $paye > 0 => 'entamee',
                    default => 'a_venir',
                }];
        });
    }

    /**
     * Ce que le client doit payer maintenant : tranches échues non soldées, sinon la prochaine tranche.
     *
     * @return array{montant:int, date:?Carbon, rang:?int, nombre:int, en_retard:bool}|null
     */
    public function aPayer(Vente $vente): ?array
    {
        $tranches = $this->tranches($vente);
        $ouvertes = $tranches->where('reste', '>', 0);
        if ($ouvertes->isEmpty()) {
            return null;
        }
        $echues = $ouvertes->filter(fn ($t) => $t['date']->lte(now()->startOfDay()));
        $prochaine = $ouvertes->first();

        return $echues->isNotEmpty()
            ? ['montant' => (int) $echues->sum('reste'), 'date' => $prochaine['date'], 'rang' => $prochaine['rang'], 'nombre' => $tranches->count(), 'en_retard' => $echues->contains(fn ($t) => $t['date']->lt(now()->startOfDay()))]
            : ['montant' => $prochaine['reste'], 'date' => $prochaine['date'], 'rang' => $prochaine['rang'], 'nombre' => $tranches->count(), 'en_retard' => false];
    }

    /** Échéance de la vente = première tranche non soldée (appelé après chaque paiement, retour ou annulation). */
    public function actualiser(Vente $vente): void
    {
        if (! $this->aUnEcheancier($vente)) {
            return;
        }
        $ouverte = $this->tranches($vente)->firstWhere('reste', '>', 0);
        if ($ouverte && ! $vente->echeance?->isSameDay($ouverte['date'])) {
            $vente->forceFill(['echeance' => $ouverte['date']])->saveQuietly();
        }
    }

    /** Report demandé par le client : la tranche en cours change de date, sans dépasser la suivante. */
    public function reporter(Vente $vente, Carbon $date): void
    {
        $tranches = $this->tranches($vente)->values();
        $i = $tranches->search(fn ($t) => $t['reste'] > 0);
        if ($i === false) {
            return;
        }
        $suivante = $tranches[$i + 1] ?? null;
        if ($suivante && $date->gte($suivante['date'])) {
            throw new OperationRefusee("La tranche {$tranches[$i]['rang']} ne peut pas passer après la suivante (".$suivante['date']->format('d/m/Y')
                .') : établissez un nouvel échéancier.');
        }
        EcheanceVente::where('vente_id', $vente->id)->where('rang', $tranches[$i]['rang'])->update(['date' => $date->toDateString()]);
    }
}
