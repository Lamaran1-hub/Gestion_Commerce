<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bloc 5 de docs/PROMPT_FINALISATION.md — quatrième métier : Restaurant / maquis.
 * Le coût de revient d'un plat réutilise déjà les kits (Kits::recalculer() additionne le coût des
 * ingrédients) : rien à faire de ce côté. Seuls le plan de salle et les commandes par table manquaient.
 * Aucun mouvement de stock avant la facturation, comme les devis : une table ouverte n'est qu'une
 * addition qui s'allonge au fil du service.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tables_restaurant', function (Blueprint $table) {
            $table->id();
            $table->foreignId('boutique_id')->constrained()->cascadeOnDelete();
            $table->string('nom', 40);
            $table->unsignedTinyInteger('capacite')->nullable();
            $table->timestamps();
            $table->unique(['boutique_id', 'nom']);
        });

        Schema::create('commandes_table', function (Blueprint $table) {
            $table->id();
            $table->foreignId('boutique_id')->constrained()->cascadeOnDelete();
            $table->foreignId('table_restaurant_id')->constrained('tables_restaurant')->cascadeOnDelete();
            $table->foreignId('client_id')->nullable()->constrained('clients')->nullOnDelete();
            $table->string('statut', 20)->default('ouverte');   // ouverte, facturee, annulee
            $table->string('note')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['boutique_id', 'statut']);
        });

        Schema::create('lignes_commande_table', function (Blueprint $table) {
            $table->id();
            $table->foreignId('commande_table_id')->constrained('commandes_table')->cascadeOnDelete();
            $table->foreignId('produit_id')->constrained('produits');
            $table->string('designation');
            $table->decimal('quantite', 12, 2);
            $table->unsignedBigInteger('prix_unitaire');
            $table->unsignedBigInteger('total');
            $table->dateTime('envoyee_cuisine_le')->nullable();
            $table->dateTime('facturee_le')->nullable();
            $table->foreignId('vente_id')->nullable()->constrained('ventes')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lignes_commande_table');
        Schema::dropIfExists('commandes_table');
        Schema::dropIfExists('tables_restaurant');
    }
};
