<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Échéancier d'un crédit (vente à tempérament) : le reste à payer découpé en tranches datées.
 * Les paiements s'imputent dans l'ordre des tranches ; l'échéance de la vente suit la première tranche non soldée,
 * si bien que retards, relances et liste des crédits fonctionnent tranche par tranche.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('echeances_vente', function (Blueprint $t) {
            $t->id();
            $t->foreignId('boutique_id')->constrained()->cascadeOnDelete();
            $t->foreignId('vente_id')->constrained('ventes')->cascadeOnDelete();
            $t->unsignedSmallInteger('rang');
            $t->date('date');
            $t->unsignedBigInteger('montant');
            $t->timestamps();
            $t->index(['vente_id', 'rang']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('echeances_vente');
    }
};
