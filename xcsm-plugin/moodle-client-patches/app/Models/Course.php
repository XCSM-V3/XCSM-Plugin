<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Xcsm\EnricherPlugin\Models\XcsmCours;

/**
 * Course (Patch Moodle-Client)
 *
 * Ce fichier est un PATCH sur le modele Course existant de Moodle-Client.
 * Il ajoute les champs et relations XCSM.
 *
 * INTEGRATION : copier le contenu de ce fichier dans le modele Course existant,
 * ou utiliser un trait (recommande pour ne pas toucher au code original) :
 *
 *   use Xcsm\EnricherPlugin\Models\Traits\HasXcsmCours;
 *   class Course extends Model {
 *       use HasXcsmCours;
 *   }
 *
 * Champs ajoutes (migration add_xcsm_fields_to_courses.php) :
 *   xcsm_cours_id  string|null
 *   xcsm_enabled   bool
 */
class Course extends Model
{
    /*
     * AJOUTER ces elements au modele Course existant :
     */

    // Ajouter a $fillable :
    // 'xcsm_cours_id',
    // 'xcsm_enabled',

    // Ajouter a $casts :
    // 'xcsm_enabled' => 'boolean',

    /**
     * Relation vers le cours XCSM synchronise.
     *
     * Retourne null si le cours n'est pas encore lie a XCSM
     * ou si le plugin n'est pas active pour ce cours.
     */
    public function xcsmCours(): HasOne
    {
        return $this->hasOne(XcsmCours::class, 'moodle_course_id');
    }

    /**
     * Indique si ce cours a un contenu XCSM disponible offline.
     */
    public function hasXcsmContentReady(): bool
    {
        return $this->xcsm_enabled
            && $this->xcsmCours !== null
            && $this->xcsmCours->statut === 'synced';
    }

    /**
     * Retourne l'URL du lecteur XCSM pour ce cours (si disponible).
     *
     * Usage dans les vues Blade :
     *   @if($course->getXcsmReaderUrl())
     *       <a href="{{ $course->getXcsmReaderUrl() }}">Lire le cours</a>
     *   @endif
     */
    public function getXcsmReaderUrl(): ?string
    {
        if (! $this->xcsm_cours_id) {
            return null;
        }
        return route('xcsm.reader.cours.show', $this->xcsm_cours_id);
    }

    /**
     * Retourne l'URL du studio XCSM pour les enseignants.
     */
    public function getXcsmStudioUrl(): string
    {
        return route('xcsm.studio.show', $this->id);
    }
}
