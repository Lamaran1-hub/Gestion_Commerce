<?php

namespace App\Models;

use App\Models\Concerns\AppartientABoutique;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Commande ouverte sur une table (Bloc 5 de docs/PROMPT_FINALISATION.md, métier Restaurant / maquis). */
class CommandeTable extends Model
{
    use AppartientABoutique;

    protected $table = 'commandes_table';

    protected $fillable = ['table_restaurant_id', 'client_id', 'statut', 'note', 'user_id'];

    public function table(): BelongsTo
    {
        return $this->belongsTo(TableRestaurant::class, 'table_restaurant_id');
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function serveur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function lignes(): HasMany
    {
        return $this->hasMany(LigneCommandeTable::class);
    }

    public function total(): int
    {
        return (int) $this->lignes->sum('total');
    }

    public function resteAFacturer(): int
    {
        return (int) $this->lignes->whereNull('facturee_le')->sum('total');
    }

    public function nomClient(): string
    {
        return $this->client?->nomComplet() ?? $this->table->nom;
    }
}
