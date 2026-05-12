<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Migration : creation de la table xcsm_sous_sections (niveau 4 de la hierarchie)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('xcsm_sous_sections', function (Blueprint $table) {
            $table->id();
            $table->string('remote_id', 36)->index()->comment('UUID SousSection Django');

            $table->foreignId('section_id')
                  ->constrained('xcsm_sections')
                  ->onDelete('cascade');

            $table->string('titre', 255);
            $table->unsignedSmallInteger('numero')->default(1);
            $table->timestamps();

            $table->index(['section_id', 'numero']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('xcsm_sous_sections');
    }
};
