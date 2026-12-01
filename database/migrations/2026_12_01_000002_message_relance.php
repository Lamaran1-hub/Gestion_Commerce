<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Message de relance crédit client modifiable (variables {client}, {montant}, {boutique}, {jours}) :
 * vide = message par défaut (voir ClientController::MESSAGE_RELANCE_DEFAUT).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('boutiques', function (Blueprint $table) {
            $table->text('message_relance')->nullable()->after('cadeau_anniversaire');
        });
    }

    public function down(): void
    {
        Schema::table('boutiques', fn (Blueprint $table) => $table->dropColumn('message_relance'));
    }
};
