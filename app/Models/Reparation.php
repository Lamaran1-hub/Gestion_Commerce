<?php

namespace App\Models;

use App\Models\Concerns\AppartientABoutique;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Fiche de prise en charge d'un appareil en réparation (Bloc 5 de docs/PROMPT_FINALISATION.md). */
class Reparation extends Model
{
    use AppartientABoutique;

    public const STATUTS = ['recu' => 'Reçu', 'diagnostic' => 'Diagnostic', 'en_reparation' => 'En réparation', 'pret' => 'Prêt', 'livre' => 'Livré', 'annule' => 'Annulé'];

    protected $fillable = [
        'numero', 'client_id', 'client_nom', 'client_telephone', 'appareil', 'numero_serie', 'panne', 'photos',
        'statut', 'notes_diagnostic', 'devis_id', 'garantie_jours', 'pret_le', 'livre_le', 'user_id',
    ];

    protected $casts = ['photos' => 'array', 'garantie_jours' => 'integer', 'pret_le' => 'datetime', 'livre_le' => 'datetime'];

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
        return ['recu' => 'etat-neutre', 'diagnostic' => 'etat-alerte', 'en_reparation' => 'etat-alerte', 'pret' => 'etat-ok', 'livre' => 'etat-ok', 'annule' => 'etat-rupture'][$this->statut];
    }

    public function enCours(): bool
    {
        return ! in_array($this->statut, ['livre', 'annule'], true);
    }

    public function garantieJusquau(): ?\Carbon\Carbon
    {
        return $this->garantie_jours && $this->livre_le ? $this->livre_le->copy()->addDays($this->garantie_jours) : null;
    }
}
