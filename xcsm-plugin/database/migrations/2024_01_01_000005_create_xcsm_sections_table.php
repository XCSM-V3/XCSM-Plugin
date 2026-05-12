<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Migration : creation de la table xcsm_sections (niveau 3 de la hierarchie)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('xcsm_sections', function (Blueprint $table) {
            $table->id();
            $table->string('remote_id', 36)->index()->comment('UUID Section Django');

            $table->foreignId('chapitre_id')
                  ->constrained('xcsm_chapitres')
                  ->onDelete('cascade');

            $table->string('titre', 255);
            $table->unsignedSmallInteger('numero')->default(1);
            $table->timestamps();

            $table->index(['chapitre_id', 'numero']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('xcsm_sections');
    }
};
