<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mise de côté : un devis avec acompte réserve sa marchandise jusqu'à sa date limite. Le client paie en plusieurs fois
 * et emporte les articles quand c'est soldé ; d'ici là, la caisse ne peut pas les vendre à quelqu'un d'autre.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('devis', function (Blueprint $t) {
            $t->dateTime('mis_de_cote_le')->nullable()->after('acompte');
            $t->foreignId('mis_de_cote_par')->nullable()->after('mis_de_cote_le')->constrained('users')->nullOnDelete();
            $t->index(['boutique_id', 'statut', 'mis_de_cote_le']);
        });
    }

    public function down(): void
    {
        Schema::table('devis', function (Blueprint $t) {
            $t->dropIndex(['boutique_id', 'statut', 'mis_de_cote_le']);
            $t->dropConstrainedForeignId('mis_de_cote_par');
            $t->dropColumn('mis_de_cote_le');
        });
    }
};
