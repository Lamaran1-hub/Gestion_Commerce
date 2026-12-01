<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bloc 5 de docs/PROMPT_FINALISATION.md — cinquième métier : École.
 * L'échéancier des frais mensuels réutilise entièrement le système d'échéancier existant (Echeanciers,
 * déjà utilisé pour les ventes à tempérament) : les frais d'un élève sont une vente à crédit normale,
 * dont l'échéancier porte les tranches mensuelles. Le reçu et la liste des impayés s'appuient sur les
 * ventes et leurs scopes existants (resteAPayer, avecReste, enRetard).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('classes_ecole', function (Blueprint $table) {
            $table->id();
            $table->foreignId('boutique_id')->constrained()->cascadeOnDelete();
            $table->string('nom', 60);
            $table->string('niveau', 60)->nullable();
            $table->timestamps();
            $table->unique(['boutique_id', 'nom']);
        });

        Schema::create('eleves', function (Blueprint $table) {
            $table->id();
            $table->foreignId('boutique_id')->constrained()->cascadeOnDelete();
            $table->foreignId('classe_ecole_id')->constrained('classes_ecole')->cascadeOnDelete();
            $table->foreignId('client_id')->constrained('clients');   // le parent, facturé et relancé comme un client normal
            $table->string('nom');
            $table->string('prenom')->nullable();
            $table->date('date_naissance')->nullable();
            $table->foreignId('vente_id')->nullable()->constrained('ventes')->nullOnDelete();   // frais de l'année en cours
            $table->boolean('actif')->default(true);
            $table->timestamps();
            $table->index(['boutique_id', 'classe_ecole_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('eleves');
        Schema::dropIfExists('classes_ecole');
    }
};
