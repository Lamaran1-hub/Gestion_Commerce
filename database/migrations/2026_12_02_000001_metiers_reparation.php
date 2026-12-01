<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bloc 5 de docs/PROMPT_FINALISATION.md — écrans par métier, premier métier : Réparation.
 * La fiche de prise en charge suit son propre statut (reçu → diagnostic → en réparation → prêt → livré) ;
 * le devis, l'acompte et la facturation finale réutilisent entièrement le système de devis existant
 * (pièces vendues = lignes de devis avec produit, main d'œuvre = ligne de devis sur un produit "service").
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reparations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('boutique_id')->constrained()->cascadeOnDelete();
            $table->string('numero', 30);
            $table->foreignId('client_id')->nullable()->constrained('clients')->nullOnDelete();
            $table->string('client_nom')->nullable();
            $table->string('client_telephone')->nullable();
            $table->string('appareil');
            $table->string('numero_serie')->nullable();
            $table->text('panne');
            $table->json('photos')->nullable();
            $table->string('statut', 20)->default('recu');   // recu, diagnostic, en_reparation, pret, livre, annule
            $table->text('notes_diagnostic')->nullable();
            $table->foreignId('devis_id')->nullable()->constrained('devis')->nullOnDelete();
            $table->unsignedSmallInteger('garantie_jours')->nullable();
            $table->dateTime('pret_le')->nullable();
            $table->dateTime('livre_le')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['boutique_id', 'numero']);
            $table->index(['boutique_id', 'statut']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reparations');
    }
};
