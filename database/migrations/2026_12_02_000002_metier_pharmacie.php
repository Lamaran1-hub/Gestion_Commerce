<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bloc 5 de docs/PROMPT_FINALISATION.md — deuxième métier : Pharmacie.
 * Les lots, la péremption et l'alerte FEFO existent déjà (Peremption) : il ne manquait que la
 * vente sur ordonnance, rattachée à une vente déjà enregistrée (même principe que les numéros
 * de série d'une garantie : une information complémentaire, jamais dans le flux critique de caisse).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ordonnances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('boutique_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vente_id')->unique()->constrained('ventes')->cascadeOnDelete();
            $table->string('prescripteur');
            $table->string('patient_nom')->nullable();
            $table->string('numero', 60)->nullable();
            $table->string('photo')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ordonnances');
    }
};
