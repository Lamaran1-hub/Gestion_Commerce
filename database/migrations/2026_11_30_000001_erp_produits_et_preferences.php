<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('produits', function (Blueprint $table) {
            // État achat, indépendant de « actif » (état vente) : un produit peut rester en vente
            // tout en n'étant plus réapprovisionné, ou l'inverse (façon Dolibarr tosell/tobuy).
            $table->boolean('achat_actif')->default(true)->after('actif');
            $table->index(['boutique_id', 'achat_actif']);
        });

        Schema::table('users', function (Blueprint $table) {
            // Préférences d'affichage mémorisées (ex. produits.par_page, produits.colonnes).
            $table->json('preferences')->nullable()->after('objectif_mensuel');
        });
    }

    public function down(): void
    {
        Schema::table('produits', function (Blueprint $table) {
            $table->dropIndex(['boutique_id', 'achat_actif']);
            $table->dropColumn('achat_actif');
        });
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('preferences');
        });
    }
};
