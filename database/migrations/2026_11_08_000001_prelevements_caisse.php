<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Prélèvements de caisse : en cours de journée, le surplus d'espèces du tiroir est remis au responsable (coffre, banque).
 * Le responsable confirme avec son code ; le prélèvement sort des espèces attendues et figure sur le rapport Z.
 * Plafond du tiroir : au-delà, la caisse invite à faire un prélèvement (moins d'argent exposé au vol).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prelevements_caisse', function (Blueprint $t) {
            $t->id();
            $t->foreignId('boutique_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();   // le caissier dont c'est le tiroir
            $t->date('jour');
            $t->unsignedBigInteger('montant');
            $t->foreignId('recu_par')->nullable()->constrained('users')->nullOnDelete();   // le responsable qui prend l'argent
            $t->string('note', 200)->nullable();
            $t->timestamps();
            $t->index(['user_id', 'jour']);
        });
        Schema::table('clotures_caisse', function (Blueprint $t) {
            $t->unsignedBigInteger('prelevements')->default(0)->after('fond_caisse');
        });
        Schema::table('boutiques', function (Blueprint $t) {
            $t->unsignedBigInteger('plafond_tiroir')->nullable()->after('delai_annulation_heures');
        });
    }

    public function down(): void
    {
        Schema::table('boutiques', fn (Blueprint $t) => $t->dropColumn('plafond_tiroir'));
        Schema::table('clotures_caisse', fn (Blueprint $t) => $t->dropColumn('prelevements'));
        Schema::dropIfExists('prelevements_caisse');
    }
};
