<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Emballages consignés (casiers, bouteilles, bouteilles de gaz…) : le client paie une consigne en emportant
 * l'emballage plein, elle lui est rendue quand il rapporte le vide. Un client connu peut aussi l'emporter en prêt.
 *
 * Chaque mouvement porte des variations signées : emballages chez le client, dont consignés, consigne détenue,
 * et argent réellement encaissé ou rendu (mode de paiement) qui entre dans la caisse du jour.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('emballages', function (Blueprint $t) {
            $t->id();
            $t->foreignId('boutique_id')->constrained()->cascadeOnDelete();
            $t->string('nom', 80);
            $t->unsignedBigInteger('consigne');   // montant de la consigne d'un emballage
            $t->boolean('actif')->default(true);
            $t->timestamps();
            $t->unique(['boutique_id', 'nom']);
        });
        Schema::table('produits', function (Blueprint $t) {
            $t->foreignId('emballage_id')->nullable()->after('garantie_mois')->constrained('emballages')->nullOnDelete();
        });
        Schema::create('mouvements_emballage', function (Blueprint $t) {
            $t->id();
            $t->foreignId('boutique_id')->constrained()->cascadeOnDelete();
            $t->foreignId('emballage_id')->constrained('emballages')->cascadeOnDelete();
            $t->foreignId('client_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('vente_id')->nullable()->constrained('ventes')->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('type', 20);                 // sortie, echange, retour, garde, annulation
            $t->integer('quantite');                // emballages chez le client (+ sortie, − retour) ; échange : nombre échangé
            $t->integer('consignes')->default(0);   // dont consignés (consigne payée)
            $t->bigInteger('depot')->default(0);    // consigne détenue pour le client
            $t->bigInteger('montant')->default(0);  // argent encaissé (+) ou rendu (−)
            $t->string('mode', 30)->nullable();
            $t->string('note', 200)->nullable();
            $t->dateTime('date_mouvement');
            $t->index(['boutique_id', 'client_id', 'emballage_id']);
            $t->index(['user_id', 'date_mouvement']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mouvements_emballage');
        Schema::table('produits', function (Blueprint $t) {
            $t->dropConstrainedForeignId('emballage_id');
        });
        Schema::dropIfExists('emballages');
    }
};
