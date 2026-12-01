<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LigneCommandeTable extends Model
{
    public $timestamps = false;

    protected $table = 'lignes_commande_table';

    protected $fillable = ['commande_table_id', 'produit_id', 'designation', 'quantite', 'prix_unitaire', 'total', 'envoyee_cuisine_le', 'facturee_le', 'vente_id'];

    protected $casts = [
        'quantite' => 'float', 'prix_unitaire' => 'integer', 'total' => 'integer',
        'envoyee_cuisine_le' => 'datetime', 'facturee_le' => 'datetime',
    ];

    public function produit(): BelongsTo
    {
        return $this->belongsTo(Produit::class)->withTrashed();
    }

    public function commande(): BelongsTo
    {
        return $this->belongsTo(CommandeTable::class, 'commande_table_id');
    }
}
