<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Xcsm\EnricherPlugin\Models\Traits\HasXcsmCours;

/**
 * Course (Patch Moodle-Client)
 *
 * Ce fichier est un PATCH sur le modele Course existant de Moodle-Client.
 *
 * INTEGRATION RECOMMANDEE (une seule ligne) :
 *
 *   use Xcsm\EnricherPlugin\Models\Traits\HasXcsmCours;
 *
 *   class Course extends Model {
 *       use HasXcsmCours;
 *   }
 *
 * Le trait apporte : xcsmCours(), hasXcsmContentReady(),
 * getXcsmReaderUrl(), getXcsmStudioUrl().
 *
 * Champs à ajouter dans $fillable :
 *   'xcsm_cours_id', 'xcsm_enabled'
 *
 * Champs à ajouter dans $casts :
 *   'xcsm_enabled' => 'boolean'
 */
class Course extends Model
{
    use HasXcsmCours;
}
