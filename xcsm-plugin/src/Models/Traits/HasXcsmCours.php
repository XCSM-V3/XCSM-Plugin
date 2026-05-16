<?php

declare(strict_types=1);

namespace Xcsm\EnricherPlugin\Models\Traits;

use Illuminate\Database\Eloquent\Relations\HasOne;
use Xcsm\EnricherPlugin\Models\XcsmCours;

/**
 * HasXcsmCours
 *
 * Trait à ajouter sur le modèle Course de Moodle-Client.
 *
 * Problème résolu :
 *   Le patch Course.php modifiait directement le modèle de Moodle-Client,
 *   créant un couplage fort. Ce trait permet à Moodle-Client d'intégrer
 *   les fonctionnalités XCSM en une seule ligne, sans que le plugin
 *   touche à leur code métier.
 *
 * Usage dans le modèle Course de Moodle-Client :
 *
 *   use Xcsm\EnricherPlugin\Models\Traits\HasXcsmCours;
 *
 *   class Course extends Model {
 *       use HasXcsmCours;
 *   }
 *
 * Champs requis sur la table courses (migration add_xcsm_fields_to_courses.php) :
 *   - xcsm_cours_id  string|null
 *   - xcsm_enabled   bool
 */
trait HasXcsmCours
{
    public function xcsmCours(): HasOne
    {
        return $this->hasOne(XcsmCours::class, 'moodle_course_id');
    }

    public function hasXcsmContentReady(): bool
    {
        return (bool) $this->xcsm_enabled
            && $this->xcsmCours !== null
            && $this->xcsmCours->statut === 'synced';
    }

    public function getXcsmReaderUrl(): ?string
    {
        if (!$this->xcsm_cours_id) {
            return null;
        }
        return route('xcsm.reader.cours.show', $this->xcsm_cours_id);
    }

    public function getXcsmStudioUrl(): string
    {
        return route('xcsm.studio.show', $this->getKey());
    }
}
