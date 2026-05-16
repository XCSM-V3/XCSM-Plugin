<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Migration Moodle-Client (patch)
 *
 * Ajoute les champs XCSM sur la table courses existante de Moodle-Client.
 * Ces champs permettent d'associer un cours Moodle a un cours XCSM
 * sans modifier la table xcsm_cours du plugin (separation des concerns).
 *
 * Champs ajoutes :
 *  xcsm_cours_id     : UUID du cours XCSM associe (nullable)
 *  xcsm_enabled      : active/desactive le plugin pour ce cours
 *  xcsm_sync_statut  : statut lu depuis xcsm_cours.statut (denormalise pour l'UI)
 *
 * A placer dans : database/migrations/Moodle-Client/
 * Lance avec : php artisan migrate
 */
return new class extends Migration
{
    public function up(): void
    {
        $table = config('xcsm.moodle_courses_table', 'courses');

        Schema::table($table, function (Blueprint $table) {
            $table->string('xcsm_cours_id', 36)->nullable()->after('id')
                  ->comment('UUID du cours dans la base Django XCSM');

            $table->boolean('xcsm_enabled')->default(false)->after('xcsm_cours_id')
                  ->comment('Active le plugin XCSM pour ce cours');

            $table->index('xcsm_cours_id', 'courses_xcsm_cours_id_idx');
        });
    }

    public function down(): void
    {
        $table = config('xcsm.moodle_courses_table', 'courses');

        Schema::table($table, function (Blueprint $table) {
            $table->dropIndex('courses_xcsm_cours_id_idx');
            $table->dropColumn(['xcsm_cours_id', 'xcsm_enabled']);
        });
    }
};
