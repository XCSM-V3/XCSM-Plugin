<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Migration : creation de la table xcsm_parties (niveau 1 de la hierarchie)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('xcsm_parties', function (Blueprint $table) {
            $table->id();
            $table->string('remote_id', 36)->index()->comment('UUID Partie Django');

            $table->foreignId('cours_id')
                  ->constrained('xcsm_cours')
                  ->onDelete('cascade');

            $table->string('titre', 255);
            $table->unsignedSmallInteger('numero')->default(1)->comment('Ordre dans le cours');
            $table->timestamps();

            // Index composite pour les jointures hierarchiques
            $table->index(['cours_id', 'numero']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('xcsm_parties');
    }
};
