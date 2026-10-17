<?php

namespace App\Models;

use App\Models\Concerns\AppartientABoutique;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Depense extends Model
{
    use AppartientABoutique;

    protected $fillable = ['motif', 'categorie', 'montant', 'mode', 'date_depense', 'note', 'user_id', 'charge_fixe_id', 'approvisionnement_id'];

    protected $casts = ['date_depense' => 'date', 'montant' => 'integer'];

    /** Charges de la période : sans les frais d'approche, déjà comptés dans le coût d'achat des marchandises. */
    public function scopeCharges(\Illuminate\Database\Eloquent\Builder $q): \Illuminate\Database\Eloquent\Builder
    {
        return $q->whereNull('approvisionnement_id');
    }

    public function approvisionnement(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Approvisionnement::class);
    }

    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
