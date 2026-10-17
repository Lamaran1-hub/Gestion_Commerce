<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Frais d'approche d'une réception (transport, dédouanement, manutention…) : répartis sur les produits reçus,
 * ils entrent dans leur coût d'achat. Payés au transporteur ou au transitaire, pas au fournisseur : ils sortent
 * de la caisse comme des dépenses rattachées à la réception, sans compter une seconde fois dans le bénéfice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('approvisionnements', function (Blueprint $t) {
            $t->unsignedBigInteger('frais')->default(0)->after('total');
            $t->string('repartition_frais', 10)->nullable()->after('frais');   // valeur | quantite
        });
        Schema::table('lignes_approvisionnement', function (Blueprint $t) {
            $t->unsignedBigInteger('frais')->default(0)->after('total');
        });
        Schema::table('depenses', function (Blueprint $t) {
            $t->foreignId('approvisionnement_id')->nullable()->after('charge_fixe_id')->constrained('approvisionnements')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('depenses', fn (Blueprint $t) => $t->dropConstrainedForeignId('approvisionnement_id'));
        Schema::table('lignes_approvisionnement', fn (Blueprint $t) => $t->dropColumn('frais'));
        Schema::table('approvisionnements', fn (Blueprint $t) => $t->dropColumn(['frais', 'repartition_frais']));
    }
};
