<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Seuil (GNF) au-delà duquel une commande fournisseur demande l'accord d'un responsable. Vide = jamais demandé. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('boutiques', function (Blueprint $table) {
            $table->unsignedBigInteger('seuil_accord_achat')->nullable()->after('plafond_credit_defaut');
        });
    }

    public function down(): void
    {
        Schema::table('boutiques', fn (Blueprint $t) => $t->dropColumn('seuil_accord_achat'));
    }
};
