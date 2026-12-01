<?php

namespace App\Services;

use App\Exceptions\OperationRefusee;
use App\Models\Client;
use App\Models\CommandeImpression;
use App\Models\JournalActivite;
use App\Models\User;
use App\Models\Vente;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Commande d'impression (Bloc 5 de docs/PROMPT_FINALISATION.md, métier Imprimerie).
 *
 * Même architecture que la réparation : la fiche pilote un devis normal (pièces, acompte, conversion
 * en vente réutilisés tels quels), avec une règle propre au métier — impossible de passer en
 * impression tant que le client n'a pas validé le bon à tirer (BAT).
 */
class ImprimerieService
{
    private const TRANSITIONS = [
        'recue' => ['annulee'],
        'devis' => ['bat_envoye', 'annulee'],
        'bat_envoye' => ['bat_valide', 'devis', 'annulee'],
        'bat_valide' => ['en_impression', 'annulee'],
        'en_impression' => ['prete', 'annulee'],
        'prete' => ['en_impression', 'annulee'],
    ];

    public function __construct(private DevisService $devis, private NumeroService $numeros)
    {
    }

    public function creer(array $d, User $auteur): CommandeImpression
    {
        $client = ! empty($d['client_id']) ? (Client::find($d['client_id']) ?? throw new OperationRefusee('Client introuvable.')) : null;
        $c = CommandeImpression::create([
            'numero' => $this->numeros->suivant('impression', 'IMP'),
            'client_id' => $client?->id, 'client_nom' => $client ? null : ($d['client_nom'] ?? null), 'client_telephone' => $d['client_telephone'] ?? null,
            'description' => $d['description'], 'quantite' => $d['quantite'] ?? null, 'user_id' => $auteur->id,
        ]);
        JournalActivite::noter('imprimerie', "Commande {$c->numero} reçue : ".$c->nomClient());

        return $c;
    }

    public function etablirDevis(CommandeImpression $c, array $lignes, bool $peutModifierPrix, User $auteur): CommandeImpression
    {
        return DB::transaction(function () use ($c, $lignes, $peutModifierPrix, $auteur) {
            $c = CommandeImpression::whereKey($c->id)->lockForUpdate()->firstOrFail();
            if ($c->devis_id) {
                throw new OperationRefusee('Cette commande a déjà un devis : ajustez-le depuis la fiche devis.');
            }
            $devis = $this->devis->creer([
                'client_id' => $c->client_id, 'client_nom' => $c->client_nom, 'client_telephone' => $c->client_telephone,
                'lignes' => $lignes, 'note' => "Impression {$c->numero}", 'origine' => 'imprimerie',
            ], $peutModifierPrix, $auteur);
            $c->update(['devis_id' => $devis->id, 'statut' => 'devis']);
            JournalActivite::noter('imprimerie', "Devis {$devis->numero} établi pour {$c->numero} : ".gnf($devis->total_ttc));

            return $c->fresh();
        });
    }

    /** Dépose le fichier de bon à tirer et le marque envoyé au client. */
    public function envoyerBat(CommandeImpression $c, ?\Illuminate\Http\UploadedFile $fichier): CommandeImpression
    {
        if ($c->statut !== 'devis') {
            throw new OperationRefusee('Le devis doit être établi avant d\'envoyer le bon à tirer.');
        }
        $d = ['statut' => 'bat_envoye', 'bat_envoye_le' => now()];
        if ($fichier) {
            if ($c->bat_fichier) {
                Storage::disk('local')->delete($c->bat_fichier);
            }
            $d['bat_fichier'] = $fichier->store('bat/'.boutique()->id, 'local');
        }
        $c->update($d);
        JournalActivite::noter('imprimerie', "BAT envoyé au client pour {$c->numero}");

        return $c->fresh();
    }

    /** Le client valide (ou refuse) le bon à tirer, en personne ou par téléphone. */
    public function validerBat(CommandeImpression $c, bool $valide, ?string $note): CommandeImpression
    {
        if ($c->statut !== 'bat_envoye') {
            throw new OperationRefusee('Aucun bon à tirer en attente de validation.');
        }
        $c->update($valide ? ['statut' => 'bat_valide', 'bat_valide_le' => now(), 'bat_note' => $note]
            : ['statut' => 'devis', 'bat_note' => $note]);
        JournalActivite::noter('imprimerie', "BAT de {$c->numero} ".($valide ? 'validé par le client' : 'refusé : ajustement du devis nécessaire'));

        return $c->fresh();
    }

    public function changerStatut(CommandeImpression $c, string $statut): CommandeImpression
    {
        if ($statut === 'annulee') {
            return $this->annulerInterne($c);
        }
        if (! in_array($statut, self::TRANSITIONS[$c->statut] ?? [], true)) {
            throw new OperationRefusee("Impossible de passer de « {$c->libelleStatut()} » à « ".CommandeImpression::STATUTS[$statut].' ».');
        }
        $c->update(['statut' => $statut]);
        JournalActivite::noter('imprimerie', "Commande {$c->numero} : {$c->libelleStatut()}");

        return $c->fresh();
    }

    /** Facturation et livraison : la livraison elle-même réutilise le système existant, sur la vente. */
    public function facturer(CommandeImpression $c, array $paiement, User $auteur): Vente
    {
        if (! $c->devis_id) {
            throw new OperationRefusee("Établissez d'abord le devis de cette commande.");
        }
        if ($c->statut !== 'prete') {
            throw new OperationRefusee('Seule une commande « Prête » peut être facturée et livrée.');
        }
        $vente = $this->devis->convertir($c->devis, $paiement, $auteur);
        $c->update(['statut' => 'livree']);
        JournalActivite::noter('imprimerie', "Commande {$c->numero} livrée, facturée en vente {$vente->numero}");

        return $vente;
    }

    private function annulerInterne(CommandeImpression $c): CommandeImpression
    {
        if (! $c->enCours()) {
            throw new OperationRefusee('Cette commande est déjà '.mb_strtolower($c->libelleStatut()).'.');
        }
        if ($c->devis_id && $c->devis->statut === 'en_cours') {
            $this->devis->annuler($c->devis, 'especes', auth()->user());
        }
        $c->update(['statut' => 'annulee']);
        JournalActivite::noter('imprimerie', "Commande {$c->numero} annulée");

        return $c->fresh();
    }
}
