<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bloc 5 de docs/PROMPT_FINALISATION.md — sixième métier : Imprimerie.
 * Même architecture que la Réparation (Bloc 5) : la fiche pilote un devis normal (pièces/acompte
 * réutilisés tels quels), avec une étape en plus propre au métier — le bon à tirer (BAT), qui bloque
 * le passage en impression tant que le client ne l'a pas validé. La livraison, une fois facturé,
 * réutilise le système de livraison existant (attaché à la vente).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('commandes_impression', function (Blueprint $table) {
            $table->id();
            $table->foreignId('boutique_id')->constrained()->cascadeOnDelete();
            $table->string('numero', 30);
            $table->foreignId('client_id')->nullable()->constrained('clients')->nullOnDelete();
            $table->string('client_nom')->nullable();
            $table->string('client_telephone')->nullable();
            $table->text('description');
            $table->unsignedInteger('quantite')->nullable();
            $table->string('statut', 20)->default('recue');   // recue, devis, bat_envoye, bat_valide, en_impression, prete, livree, annulee
            $table->foreignId('devis_id')->nullable()->constrained('devis')->nullOnDelete();
            $table->string('bat_fichier')->nullable();
            $table->dateTime('bat_envoye_le')->nullable();
            $table->dateTime('bat_valide_le')->nullable();
            $table->string('bat_note')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['boutique_id', 'numero']);
            $table->index(['boutique_id', 'statut']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commandes_impression');
    }
};
