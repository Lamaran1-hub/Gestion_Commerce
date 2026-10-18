<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Avances sur salaire : l'argent remis à un employé en cours de mois (sortie de caisse = dépense « Salaires »),
 * retenu sur son salaire quand la charge fixe correspondante est payée (le salaire versé est alors le net).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('charges_fixes', function (Blueprint $t) {
            $t->foreignId('employe_id')->nullable()->after('categorie')->constrained('users')->nullOnDelete();
        });
        Schema::create('avances_salaire', function (Blueprint $t) {
            $t->id();
            $t->foreignId('boutique_id')->constrained()->cascadeOnDelete();
            $t->foreignId('employe_id')->constrained('users')->cascadeOnDelete();
            $t->unsignedBigInteger('montant');
            $t->string('motif', 150)->nullable();
            $t->foreignId('depense_id')->constrained('depenses')->cascadeOnDelete();            // la sortie d'argent
            $t->foreignId('retenue_depense_id')->nullable()->constrained('depenses')->nullOnDelete(); // le salaire qui l'a retenue
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();                 // accordée par
            $t->timestamps();
            $t->index(['boutique_id', 'employe_id', 'retenue_depense_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('avances_salaire');
        Schema::table('charges_fixes', function (Blueprint $t) {
            $t->dropConstrainedForeignId('employe_id');
        });
    }
};
