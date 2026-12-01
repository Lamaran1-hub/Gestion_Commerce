<?php

namespace App\Models;

use App\Models\Concerns\AppartientABoutique;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Chantier (Bloc 5 de docs/PROMPT_FINALISATION.md, métier BTP / bureau d'études). */
class Chantier extends Model
{
    use AppartientABoutique;

    public const STATUTS = ['en_cours' => 'En cours', 'termine' => 'Terminé', 'suspendu' => 'Suspendu'];

    protected $fillable = ['numero', 'nom', 'client_id', 'adresse', 'description', 'montant_marche', 'statut', 'user_id'];

    protected $casts = ['montant_marche' => 'integer'];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class)->withTrashed();
    }

    public function situations(): HasMany
    {
        return $this->hasMany(SituationChantier::class)->orderBy('numero_situation');
    }

    public function avancementActuel(): float
    {
        return (float) ($this->situations->last()?->avancement_pct ?? 0);
    }

    public function totalFacture(): int
    {
        return (int) $this->situations->sum('montant_situation');
    }

    public function libelleStatut(): string
    {
        return self::STATUTS[$this->statut];
    }
}
