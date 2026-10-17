<?php

namespace App\Models;

use App\Models\Concerns\AppartientABoutique;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Espèces retirées du tiroir d'un caissier en cours de journée et remises au responsable (coffre, banque). */
class PrelevementCaisse extends Model
{
    use AppartientABoutique;

    protected $table = 'prelevements_caisse';

    protected $fillable = ['boutique_id', 'user_id', 'jour', 'montant', 'recu_par', 'note'];

    protected $casts = ['jour' => 'date', 'montant' => 'integer'];

    public function caissier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function responsable(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recu_par');
    }
}
