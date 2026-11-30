<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Code personnel (4 à 6 chiffres, haché) : tout vendeur actif peut en choisir un depuis son profil pour
 * s'identifier rapidement sur une caisse partagée (« Changer de vendeur »), sans taper son mot de passe.
 * Distinct du code d'accord du responsable (remise/annulation), qui garde son rôle et ses règles propres.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->string('code_personnel')->nullable()->after('code_accord');
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('code_personnel'));
    }
};
