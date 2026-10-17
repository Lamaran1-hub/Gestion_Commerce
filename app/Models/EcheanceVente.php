<?php

namespace App\Models;

use App\Models\Concerns\AppartientABoutique;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Tranche d'un échéancier de crédit : montant à payer avant une date. */
class EcheanceVente extends Model
{
    use AppartientABoutique;

    protected $table = 'echeances_vente';

    protected $fillable = ['vente_id', 'rang', 'date', 'montant'];

    protected $casts = ['date' => 'date', 'montant' => 'integer', 'rang' => 'integer'];

    public function vente(): BelongsTo
    {
        return $this->belongsTo(Vente::class);
    }
}
