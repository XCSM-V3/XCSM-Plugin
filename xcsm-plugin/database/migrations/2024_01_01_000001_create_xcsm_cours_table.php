<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Migration : creation de la table xcsm_cours
 *
 * Table racine de la hierarchie pedagogique XCSM dans Moodle-Client.
 * Chaque entree correspond a un cours Django XCSM synchronise localement.
 * Le champ moodle_course_id assure le mapping avec le cours Moodle-Client.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('xcsm_cours', function (Blueprint $table) {
            $table->id();

            // UUID du cours dans la base Django XCSM (cle de mapping remote)
            $table->string('remote_id', 36)->unique()->comment('UUID cours XCSM Django');

            // Mapping avec le cours dans Moodle-Client (nullable car la sync
            // peut etre declenchee avant que le cours Moodle existe)
            $table->unsignedBigInteger('moodle_course_id')->nullable()->index()
                  ->comment('ID du cours dans Moodle-Client');

            $table->string('titre', 255)->comment('Titre du cours');
            $table->text('description')->nullable();
            $table->string('matiere_code', 50)->nullable()->comment('Code de la matiere XCSM');
            $table->string('enseignant_uuid', 36)->nullable()->comment('UUID enseignant XCSM');

            // Flag de publication (mirrore depuis Django)
            $table->boolean('est_publie')->default(true)->comment('Cours publie dans Django');

            // Statut de synchronisation
            $table->enum('statut', ['not_synced', 'pending', 'syncing', 'synced', 'error'])
                  ->default('not_synced')
                  ->index()
                  ->comment('Etat de la derniere synchronisation');

            $table->string('error_reason', 1000)->nullable()
                  ->comment('Message d erreur si statut = error');

            $table->timestamp('last_synced_at')->nullable()
                  ->comment('Date de la derniere synchronisation reussie');

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('xcsm_cours');
    }
};
