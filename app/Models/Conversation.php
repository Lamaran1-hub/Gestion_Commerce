<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Fil de messagerie d'équipe : canal de boutique ou message direct (Bloc 6 de docs/PROMPT_FINALISATION.md). */
class Conversation extends Model
{
    protected $fillable = ['type', 'boutique_id', 'cle_paire'];

    public function boutique(): BelongsTo
    {
        return $this->belongsTo(Boutique::class);
    }

    public function participants(): HasMany
    {
        return $this->hasMany(ConversationParticipant::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(MessageEquipe::class)->oldest('id');
    }

    public function dernierMessage(): ?MessageEquipe
    {
        return $this->messages()->latest('id')->first();
    }

    /** L'utilisateur peut-il lire/écrire dans ce fil ? Vérifié à chaque accès, jamais seulement à la création. */
    public function accessiblePar(User $user): bool
    {
        return $this->type === 'boutique'
            ? $this->boutique_id === $user->boutique_id
            : $this->participants()->where('user_id', $user->id)->exists();
    }

    public function nomPour(User $utilisateur): string
    {
        if ($this->type === 'boutique') {
            return $this->boutique->nom;
        }
        $autre = $this->participants->firstWhere('user_id', '!=', $utilisateur->id);

        return $autre?->user?->nomComplet() ?? 'Conversation';
    }
}
