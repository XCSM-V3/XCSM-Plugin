<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Migration : creation de la table xcsm_documents
 *
 * Reference les fichiers sources (PDF/DOCX) uploades par les enseignants
 * dans XCSM. Sert de pont vers MongoDB via mongo_transforme_id.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('xcsm_documents', function (Blueprint $table) {
            $table->id();
            $table->string('remote_id', 36)->unique()->comment('UUID FichierSource Django');

            // Lien vers le cours local (la suppression du cours supprime le document)
            $table->foreignId('xcsm_cours_id')
                  ->constrained('xcsm_cours')
                  ->onDelete('cascade');

            $table->string('titre', 255);

            // Cle vers MongoDB - conservee pour reference mais le contenu est
            // deja materialise dans xcsm_granules.contenu_html
            $table->string('mongo_transforme_id', 100)->nullable()
                  ->comment('ID MongoDB document transforme');

            $table->enum('statut_traitement', ['EN_ATTENTE', 'TRAITE', 'ERREUR'])
                  ->default('EN_ATTENTE');

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('xcsm_documents');
    }
};
