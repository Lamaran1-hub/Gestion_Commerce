<?php

namespace App\Models;

use App\Models\Concerns\AppartientABoutique;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Élève d'une école (Bloc 5 de docs/PROMPT_FINALISATION.md). */
class Eleve extends Model
{
    use AppartientABoutique;

    protected $fillable = ['classe_ecole_id', 'client_id', 'nom', 'prenom', 'date_naissance', 'vente_id', 'actif'];

    protected $casts = ['date_naissance' => 'date', 'actif' => 'boolean'];

    public function classe(): BelongsTo
    {
        return $this->belongsTo(ClasseEcole::class, 'classe_ecole_id');
    }

    public function responsable(): BelongsTo
    {
        return $this->belongsTo(Client::class, 'client_id');
    }

    public function vente(): BelongsTo
    {
        return $this->belongsTo(Vente::class);
    }

    public function nomComplet(): string
    {
        return trim("{$this->prenom} {$this->nom}");
    }
}
