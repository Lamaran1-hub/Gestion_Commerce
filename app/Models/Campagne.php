<?php

namespace App\Models;

use App\Models\Concerns\AppartientABoutique;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/** Campagne publicitaire : lien suivi vers la vitrine, produits mis en avant, budget et résultats. */
class Campagne extends Model
{
    use AppartientABoutique;

    public const CANAUX = [
        'whatsapp' => ['Statut / groupes WhatsApp', 'whatsapp'],
        'facebook' => ['Facebook', 'facebook'],
        'tiktok' => ['TikTok', 'tiktok'],
        'instagram' => ['Instagram', 'instagram'],
        'sms' => ['SMS', 'chat-text'],
        'affiche' => ['Affiche / flyer', 'image'],
        'autre' => ['Autre', 'megaphone'],
    ];

    protected $fillable = ['nom', 'canal', 'code', 'message', 'budget', 'debut', 'fin', 'actif', 'user_id'];

    protected $casts = ['debut' => 'date', 'fin' => 'date', 'budget' => 'integer', 'visites' => 'integer', 'actif' => 'boolean'];

    public function produits(): BelongsToMany
    {
        return $this->belongsToMany(Produit::class, 'campagne_produit');
    }

    public function commandes(): HasMany
    {
        return $this->hasMany(Devis::class);
    }

    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** Code court et lisible (sans 0/O ni 1/I), unique dans la boutique. */
    public static function nouveauCode(): string
    {
        do {
            $code = Str::lower(substr(str_shuffle(str_repeat('abcdefghjkmnpqrstuvwxyz23456789', 3)), 0, 6));
        } while (static::where('code', $code)->exists());

        return $code;
    }

    /** en_cours, programmee, terminee ou arretee */
    public function etat(): string
    {
        return match (true) {
            ! $this->actif => 'arretee',
            $this->debut->isAfter(today()) => 'programmee',
            $this->fin && $this->fin->isBefore(today()) => 'terminee',
            default => 'en_cours',
        };
    }

    public function scopeEnCours($q)
    {
        return $q->where('actif', true)->whereDate('debut', '<=', today())
            ->where(fn ($q) => $q->whereNull('fin')->orWhereDate('fin', '>=', today()));
    }

    public function lien(): string
    {
        return route('vitrine.index', [$this->boutique->slug, 'c' => $this->code]);
    }

    public function libelleCanal(): string
    {
        return self::CANAUX[$this->canal][0] ?? $this->canal;
    }
}
