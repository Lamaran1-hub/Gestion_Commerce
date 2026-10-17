<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Campagnes publicitaires : un lien suivi vers la vitrine (statut WhatsApp, publication Facebook boostée, affiche…).
 * Les visites arrivées par ce lien et les commandes passées ensuite sont comptées, pour savoir ce que la pub rapporte.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('campagnes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('boutique_id')->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $t->string('nom', 80);
            $t->string('canal', 20);                     // whatsapp, facebook, tiktok, instagram, sms, affiche, autre
            $t->string('code', 12);                      // dans le lien : /vitrine/<boutique>?c=<code>
            $t->string('message', 200)->nullable();      // bandeau montré aux visiteurs venus par le lien
            $t->unsignedBigInteger('budget')->default(0); // dépensé pour la pub (sponsorisation, impression…)
            $t->date('debut');
            $t->date('fin')->nullable();
            $t->unsignedInteger('visites')->default(0);
            $t->boolean('actif')->default(true);
            $t->timestamps();
            $t->unique(['boutique_id', 'code']);
        });
        Schema::create('campagne_produit', function (Blueprint $t) {
            $t->foreignId('campagne_id')->constrained('campagnes')->cascadeOnDelete();
            $t->foreignId('produit_id')->constrained('produits')->cascadeOnDelete();
            $t->primary(['campagne_id', 'produit_id']);
        });
        Schema::table('devis', function (Blueprint $t) {
            $t->foreignId('campagne_id')->nullable()->after('origine')->constrained('campagnes')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('devis', function (Blueprint $t) {
            $t->dropConstrainedForeignId('campagne_id');
        });
        Schema::dropIfExists('campagne_produit');
        Schema::dropIfExists('campagnes');
    }
};
