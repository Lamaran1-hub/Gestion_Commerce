<?php

namespace App\Models;

use App\Models\Concerns\AppartientABoutique;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Classe d'une école (Bloc 5 de docs/PROMPT_FINALISATION.md). */
class ClasseEcole extends Model
{
    use AppartientABoutique;

    protected $table = 'classes_ecole';

    protected $fillable = ['nom', 'niveau'];

    public function eleves(): HasMany
    {
        return $this->hasMany(Eleve::class, 'classe_ecole_id');
    }
}
