<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Migration : creation de la table xcsm_chapitres (niveau 2 de la hierarchie)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('xcsm_chapitres', function (Blueprint $table) {
            $table->id();
            $table->string('remote_id', 36)->index()->comment('UUID Chapitre Django');

            $table->foreignId('partie_id')
                  ->constrained('xcsm_parties')
                  ->onDelete('cascade');

            $table->string('titre', 255);
            $table->unsignedSmallInteger('numero')->default(1);
            $table->timestamps();

            $table->index(['partie_id', 'numero']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('xcsm_chapitres');
    }
};
