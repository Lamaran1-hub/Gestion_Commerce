<?php

namespace App\Models;

use App\Models\Concerns\AppartientABoutique;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Situation de travaux (Bloc 5 de docs/PROMPT_FINALISATION.md, métier BTP / bureau d'études). */
class SituationChantier extends Model
{
    use AppartientABoutique;

    protected $table = 'situations_chantier';

    protected $fillable = ['chantier_id', 'numero_situation', 'date', 'avancement_pct', 'montant_situation', 'vente_id'];

    protected $casts = ['date' => 'date', 'avancement_pct' => 'float', 'montant_situation' => 'integer'];

    public function chantier(): BelongsTo
    {
        return $this->belongsTo(Chantier::class);
    }

    public function vente(): BelongsTo
    {
        return $this->belongsTo(Vente::class);
    }
}
