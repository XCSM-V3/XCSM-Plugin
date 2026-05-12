<?php

declare(strict_types=1);

namespace Xcsm\EnricherPlugin\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * XcsmDocument — Modele representant le FichierSource Django dans la base locale.
 *
 * Reference le fichier PDF original et l'ID de sa version transformee
 * dans MongoDB (mongo_transforme_id).
 * Table : xcsm_documents
 *
 * @property int         $id
 * @property string      $remote_id         UUID du FichierSource dans Django
 * @property int         $xcsm_cours_id     FK vers xcsm_cours
 * @property string      $titre             Nom du document
 * @property string|null $mongo_transforme_id  ID MongoDB du document transforme
 * @property string      $statut_traitement EN_ATTENTE|TRAITE|ERREUR
 */
class XcsmDocument extends Model
{
    protected $table = 'xcsm_documents';

    protected $fillable = [
        'remote_id',
        'xcsm_cours_id',
        'titre',
        'mongo_transforme_id',
        'statut_traitement',
    ];

    /** Le document appartient a un cours local. */
    public function cours(): BelongsTo
    {
        return $this->belongsTo(XcsmCours::class, 'xcsm_cours_id');
    }
}
