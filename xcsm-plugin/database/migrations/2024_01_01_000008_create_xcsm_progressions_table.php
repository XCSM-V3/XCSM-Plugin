<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Migration : creation de la table xcsm_progressions
 *
 * Suivi de consultation des granules par les etudiants.
 * Contrainte unique (user_id, granule_id) pour garantir l'idempotence.
 *
 * Cette table est remplie :
 *  1. En temps reel si l'etudiant est connecte (fetch POST /xcsm/progression)
 *  2. En lot a la reconnexion (batch depuis localStorage)
 *
 * Elle peut etre re-synchronisee vers Django via
 *  POST /api/v1/progressions/ (endpoint XCSM a creer en Phase 2).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('xcsm_progressions', function (Blueprint $table) {
            $table->id();

            // FK vers l'utilisateur Moodle-Client (table users)
            $table->foreignId('user_id')
                  ->constrained('users')
                  ->onDelete('cascade');

            // FK vers le granule consulte
            $table->foreignId('granule_id')
                  ->constrained('xcsm_granules')
                  ->onDelete('cascade');

            $table->unsignedSmallInteger('nb_consultations')->default(1)
                  ->comment('Nombre total de consultations de ce granule');

            $table->timestamp('date_consultation')->useCurrent()
                  ->comment('Date de la derniere consultation');

            // Pas de updated_at (date_consultation suffit)
            $table->timestamp('created_at')->useCurrent();

            // Un etudiant ne peut avoir qu'une entree par granule
            $table->unique(['user_id', 'granule_id'], 'xcsm_prog_unique');

            $table->index('user_id');
            $table->index('granule_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('xcsm_progressions');
    }
};
