<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Message de la messagerie d'équipe (Bloc 6 de docs/PROMPT_FINALISATION.md). */
class MessageEquipe extends Model
{
    public $timestamps = false;

    protected $table = 'messages_equipe';

    protected $fillable = ['conversation_id', 'user_id', 'corps', 'type', 'fichier', 'created_at'];

    protected $casts = ['created_at' => 'datetime'];

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
