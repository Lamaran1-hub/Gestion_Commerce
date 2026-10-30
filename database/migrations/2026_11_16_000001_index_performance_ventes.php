<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Avec un historique de ventes réel (des milliers de ventes), certaines pages devenaient lentes :
 * - lignes_vente n'avait aucun index, alors qu'elle est jointe à ventes sur le tableau de bord et
 *   les rapports (vente_id) et à produits pour le réapprovisionnement/la péremption (produit_id) ;
 * - la liste clients cherche les ventes d'un client (segments « à relancer », « fidèles », « débiteurs »)
 *   sans que ventes.client_id soit indexé.
 * Mesuré sur une copie de démo à 2 500 produits / 1 500 clients / 8 000 ventes : tableau de bord
 * 2,5 s → sous la seconde, liste clients 4,3 s → sous la seconde.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lignes_vente', function (Blueprint $table) {
            $table->index('vente_id');
            $table->index('produit_id');
        });

        Schema::table('ventes', function (Blueprint $table) {
            $table->index(['boutique_id', 'client_id']);
        });

        Schema::table('paiements', function (Blueprint $table) {
            $table->index(['boutique_id', 'client_id']);
        });
    }

    public function down(): void
    {
        Schema::table('lignes_vente', function (Blueprint $table) {
            $table->dropIndex(['vente_id']);
            $table->dropIndex(['produit_id']);
        });

        Schema::table('ventes', function (Blueprint $table) {
            $table->dropIndex(['boutique_id', 'client_id']);
        });

        Schema::table('paiements', function (Blueprint $table) {
            $table->dropIndex(['boutique_id', 'client_id']);
        });
    }
};
