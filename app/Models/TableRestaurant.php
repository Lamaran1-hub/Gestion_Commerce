<?php

namespace App\Models;

use App\Models\Concerns\AppartientABoutique;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** Table d'un restaurant / maquis (Bloc 5 de docs/PROMPT_FINALISATION.md). */
class TableRestaurant extends Model
{
    use AppartientABoutique;

    protected $table = 'tables_restaurant';

    protected $fillable = ['nom', 'capacite'];

    protected $casts = ['capacite' => 'integer'];

    public function commandes(): HasMany
    {
        return $this->hasMany(CommandeTable::class);
    }

    public function commandeOuverte(): HasOne
    {
        return $this->hasOne(CommandeTable::class)->where('statut', 'ouverte')->latest('id');
    }

    public function estOccupee(): bool
    {
        return $this->commandeOuverte !== null;
    }
}
