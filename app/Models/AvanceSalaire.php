<?php

namespace App\Models;

use App\Models\Concerns\AppartientABoutique;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Argent avancé à un employé sur son salaire du mois ; « en cours » tant qu'aucun salaire ne l'a retenu. */
class AvanceSalaire extends Model
{
    use AppartientABoutique;

    protected $table = 'avances_salaire';

    protected $fillable = ['boutique_id', 'employe_id', 'montant', 'motif', 'depense_id', 'retenue_depense_id', 'user_id'];

    protected $casts = ['montant' => 'integer'];

    public function scopeEnCours(Builder $q): Builder
    {
        return $q->whereNull('retenue_depense_id');
    }

    public function employe(): BelongsTo
    {
        return $this->belongsTo(User::class, 'employe_id');
    }

    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function depense(): BelongsTo
    {
        return $this->belongsTo(Depense::class);
    }

    public function retenue(): BelongsTo
    {
        return $this->belongsTo(Depense::class, 'retenue_depense_id');
    }
}
