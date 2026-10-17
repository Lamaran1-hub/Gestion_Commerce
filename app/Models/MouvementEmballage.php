<?php

namespace App\Models;

use App\Models\Concerns\AppartientABoutique;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Mouvement d'emballages consignés : sortie (consigne payée ou prêt), échange contre des vides, retour des vides,
 * emballage gardé ou cassé par le client, vente annulée. Quantités et montants sont des variations signées.
 */
class MouvementEmballage extends Model
{
    use AppartientABoutique;

    public $timestamps = false;

    protected $table = 'mouvements_emballage';

    protected $fillable = ['emballage_id', 'client_id', 'vente_id', 'user_id', 'type', 'quantite', 'consignes', 'depot', 'montant', 'mode', 'note', 'date_mouvement'];

    protected $casts = ['quantite' => 'integer', 'consignes' => 'integer', 'depot' => 'integer', 'montant' => 'integer', 'date_mouvement' => 'datetime'];

    public function emballage(): BelongsTo
    {
        return $this->belongsTo(Emballage::class);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function vente(): BelongsTo
    {
        return $this->belongsTo(Vente::class);
    }

    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function libelle(): string
    {
        return match ($this->type) {
            'sortie' => $this->montant > 0 ? 'Emporté, consigne payée' : 'Prêté (consigne non payée)',
            'echange' => 'Échangé contre des vides',
            'retour' => $this->montant < 0 ? 'Vides rapportés, consigne rendue' : 'Vides rapportés',
            'garde' => 'Gardé ou cassé par le client',
            'annulation' => 'Vente annulée',
            default => $this->type,
        };
    }
}
