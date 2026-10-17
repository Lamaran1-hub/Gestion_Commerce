<?php

namespace App\Models;

use App\Models\Concerns\AppartientABoutique;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Type d'emballage consigné (casier, bouteille, bouteille de gaz…) et montant de sa consigne. */
class Emballage extends Model
{
    use AppartientABoutique;

    protected $fillable = ['nom', 'consigne', 'actif'];

    protected $casts = ['consigne' => 'integer', 'actif' => 'boolean'];

    public function produits(): HasMany
    {
        return $this->hasMany(Produit::class);
    }

    public function mouvements(): HasMany
    {
        return $this->hasMany(MouvementEmballage::class);
    }
}
