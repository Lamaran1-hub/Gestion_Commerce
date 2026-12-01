<?php

namespace App\Models;

use App\Models\Concerns\AppartientABoutique;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Commande d'impression (Bloc 5 de docs/PROMPT_FINALISATION.md, métier Imprimerie). */
class CommandeImpression extends Model
{
    use AppartientABoutique;

    protected $table = 'commandes_impression';

    public const STATUTS = [
        'recue' => 'Reçue', 'devis' => 'Devis établi', 'bat_envoye' => 'BAT envoyé', 'bat_valide' => 'BAT validé',
        'en_impression' => 'En impression', 'prete' => 'Prête', 'livree' => 'Livrée', 'annulee' => 'Annulée',
    ];

    protected $fillable = [
        'numero', 'client_id', 'client_nom', 'client_telephone', 'description', 'quantite', 'statut',
        'devis_id', 'bat_fichier', 'bat_envoye_le', 'bat_valide_le', 'bat_note', 'user_id',
    ];

    protected $casts = ['quantite' => 'integer', 'bat_envoye_le' => 'datetime', 'bat_valide_le' => 'datetime'];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class)->withTrashed();
    }

    public function devis(): BelongsTo
    {
        return $this->belongsTo(Devis::class);
    }

    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function nomClient(): string
    {
        return $this->client?->nomComplet() ?? ($this->client_nom ?: 'Client comptoir');
    }

    public function telephone(): ?string
    {
        return $this->client?->telephone ?? $this->client_telephone;
    }

    public function libelleStatut(): string
    {
        return self::STATUTS[$this->statut];
    }

    public function classeStatut(): string
    {
        return ['recue' => 'etat-neutre', 'devis' => 'etat-neutre', 'bat_envoye' => 'etat-alerte', 'bat_valide' => 'etat-alerte',
            'en_impression' => 'etat-alerte', 'prete' => 'etat-ok', 'livree' => 'etat-ok', 'annulee' => 'etat-rupture'][$this->statut];
    }

    public function enCours(): bool
    {
        return ! in_array($this->statut, ['livree', 'annulee'], true);
    }
}
