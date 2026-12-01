<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bloc 5 de docs/PROMPT_FINALISATION.md — septième et dernier métier : BTP / bureau d'études.
 * Chaque situation de travaux, une fois établie, se facture en vente normale ; son échéancier, si le
 * client paie en plusieurs fois, réutilise tel quel le système existant (Echeanciers) — rien de
 * nouveau côté paiement.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chantiers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('boutique_id')->constrained()->cascadeOnDelete();
            $table->string('numero', 30);
            $table->string('nom');
            $table->foreignId('client_id')->constrained('clients');
            $table->string('adresse')->nullable();
            $table->text('description')->nullable();
            $table->unsignedBigInteger('montant_marche');
            $table->string('statut', 20)->default('en_cours');   // en_cours, termine, suspendu
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['boutique_id', 'numero']);
        });

        Schema::create('situations_chantier', function (Blueprint $table) {
            $table->id();
            $table->foreignId('boutique_id')->constrained()->cascadeOnDelete();
            $table->foreignId('chantier_id')->constrained('chantiers')->cascadeOnDelete();
            $table->unsignedSmallInteger('numero_situation');
            $table->date('date');
            $table->decimal('avancement_pct', 5, 2);
            $table->unsignedBigInteger('montant_situation');
            $table->foreignId('vente_id')->nullable()->constrained('ventes')->nullOnDelete();
            $table->timestamps();
            $table->unique(['chantier_id', 'numero_situation']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('situations_chantier');
        Schema::dropIfExists('chantiers');
    }
};
