<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Relève de caisse : le caissier qui termine son service clôture et remet le tiroir à un collègue le jour même.
 * Le montant remis devient le fond attendu du collègue (au lieu de servir de fond au même caissier le lendemain).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clotures_caisse', function (Blueprint $t) {
            $t->foreignId('remis_a')->nullable()->after('laisse_en_caisse')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('clotures_caisse', fn (Blueprint $t) => $t->dropConstrainedForeignId('remis_a'));
    }
};
