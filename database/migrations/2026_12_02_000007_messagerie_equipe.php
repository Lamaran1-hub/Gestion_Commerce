<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bloc 6 de docs/PROMPT_FINALISATION.md — messagerie d'équipe.
 * Deux types de fils : « boutique » (canal partagé, un par boutique) et « direct » (entre deux
 * membres de l'entreprise, identifié par une clé de paire pour retrouver/éviter les doublons).
 * L'accès à un fil se vérifie à chaque lecture/écriture (appartenance à la boutique pour un canal,
 * ligne de participation pour un direct) — jamais seulement à la création.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('conversations', function (Blueprint $table) {
            $table->id();
            $table->string('type', 10);   // boutique, direct
            $table->foreignId('boutique_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('cle_paire', 40)->nullable()->unique();   // "idMin-idMax" pour un direct
            $table->timestamps();   // updated_at avancé à chaque nouveau message, pour trier la liste
        });

        Schema::create('conversation_participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->dateTime('lu_jusqua_le')->nullable();
            $table->timestamps();
            $table->unique(['conversation_id', 'user_id']);
        });

        Schema::create('messages_equipe', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained();
            $table->text('corps')->nullable();
            $table->string('type', 10)->default('texte');   // texte, photo, audio
            $table->string('fichier')->nullable();
            $table->dateTime('created_at')->nullable();
            $table->index(['conversation_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messages_equipe');
        Schema::dropIfExists('conversation_participants');
        Schema::dropIfExists('conversations');
    }
};
