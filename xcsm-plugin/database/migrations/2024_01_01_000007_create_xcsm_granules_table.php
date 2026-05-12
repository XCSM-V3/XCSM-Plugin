<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Migration : creation de la table xcsm_granules
 *
 * TABLE CENTRALE de l'architecture Offline-First.
 *
 * Le contenu HTML des granules est denormalise depuis MongoDB et
 * stocke dans contenu_html (LONGTEXT) lors de la synchronisation.
 * contenu_texte_brut est indexe FULLTEXT pour la recherche offline.
 *
 * Points critiques :
 *  - LONGTEXT pour contenu_html : un cours peut avoir des granules
 *    de plusieurs Ko chacun. Ne PAS utiliser TEXT (limite 65535 octets).
 *  - FULLTEXT INDEX sur (titre, contenu_texte_brut) : permet la
 *    recherche en mode BOOLEAN sans dependance reseau.
 *  - Le moteur InnoDB supporte FULLTEXT depuis MySQL 5.6+.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('xcsm_granules', function (Blueprint $table) {
            $table->id();
            $table->string('remote_id', 36)->index()->comment('UUID Granule Django');

            $table->foreignId('sous_section_id')
                  ->constrained('xcsm_sous_sections')
                  ->onDelete('cascade');

            // Champ denormalise pour les requetes rapides par cours (evite 4 jointures)
            $table->unsignedBigInteger('cours_id_cached')->nullable()->index()
                  ->comment('Denormalise depuis xcsm_cours.id pour requetes rapides');

            // Reference MongoDB (conservee pour traçabilite)
            $table->string('mongo_contenu_id', 100)->nullable()
                  ->comment('ID MongoDB du document de contenu original');

            $table->string('titre', 500);

            // CONTENU DENORMALISE — coeur du principe Offline-First
            // Taille typique : 500 octets a 50 Ko par granule
            $table->longText('contenu_html')
                  ->comment('HTML purifie materialise depuis MongoDB');

            // Version texte brut pour l'index FULLTEXT
            $table->longText('contenu_texte_brut')
                  ->comment('contenu_html sans balises — indexe FULLTEXT');

            $table->string('type_contenu', 50)->default('texte')
                  ->comment('texte|image|video|exercice|formule');

            $table->unsignedSmallInteger('source_pdf_page')->nullable()
                  ->comment('Numero de page PDF source (tracabilite)');

            $table->unsignedSmallInteger('ordre')->default(0)
                  ->comment('Ordre dans la sous-section');

            $table->timestamps();

            // Index FULLTEXT pour la recherche offline (MySQL InnoDB 5.6+)
            if (\Illuminate\Support\Facades\DB::connection()->getDriverName() !== 'sqlite') {
                $table->fullText(['titre', 'contenu_texte_brut'], 'xcsm_granules_fulltext')
                      ->language('ngram'); // Supporte les langues sans espaces (optionnel)
            }

            $table->index(['sous_section_id', 'ordre']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('xcsm_granules');
    }
};
