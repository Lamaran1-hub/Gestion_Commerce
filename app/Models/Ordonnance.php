<?php

namespace App\Models;

use App\Models\Concerns\AppartientABoutique;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Ordonnance d'une vente en pharmacie (Bloc 5 de docs/PROMPT_FINALISATION.md). */
class Ordonnance extends Model
{
    use AppartientABoutique;

    protected $fillable = ['vente_id', 'prescripteur', 'patient_nom', 'numero', 'photo', 'user_id'];

    public function vente(): BelongsTo
    {
        return $this->belongsTo(Vente::class);
    }

    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
