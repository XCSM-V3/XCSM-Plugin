<?php

declare(strict_types=1);

namespace Xcsm\EnricherPlugin\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * XcsmProgression — Suivi de consultation d'un granule par un etudiant.
 *
 * Fonctionne en mode offline-first :
 *  - L'ecriture est tentee depuis le composant Blade (fetch fire-and-forget).
 *  - Si l'etudiant est offline, localStorage conserve les IDs visites.
 *  - A la reconnexion, les consultations manquantes sont re-soumises.
 *
 * Table : xcsm_progressions
 *
 * @property int              $id
 * @property int              $user_id           FK vers users (Moodle-Client)
 * @property int              $granule_id        FK vers xcsm_granules
 * @property int              $nb_consultations  Nombre de fois consulte
 * @property \Carbon\Carbon   $date_consultation Date de derniere consultation
 */
class XcsmProgression extends Model
{
    protected $table = 'xcsm_progressions';

    // Pas de champ updated_at (inutile pour le tracking)
    public const UPDATED_AT = null;

    protected $fillable = [
        'user_id',
        'granule_id',
        'nb_consultations',
        'date_consultation',
    ];

    protected $casts = [
        'user_id'           => 'integer',
        'granule_id'        => 'integer',
        'nb_consultations'  => 'integer',
        'date_consultation' => 'datetime',
    ];

    public function granule(): BelongsTo
    {
        return $this->belongsTo(XcsmGranule::class, 'granule_id');
    }

    /** L'utilisateur Moodle-Client associe. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(\App\Models\User::class, 'user_id');
    }

    // =========================================================================
    // METHODES STATIQUES UTILITAIRES
    // =========================================================================

    /**
     * Retourne la liste des IDs de granules vus par un utilisateur.
     * Utilise pour initialiser l'etat 'visited' de Alpine.js.
     *
     * @param  int      $userId
     * @param  int|null $coursId  Filtrer par cours (via cours_id_cached)
     * @return array              Liste d'IDs de granules
     */
    public static function granulesVusPourUser(int $userId, ?int $coursId = null): array
    {
        $query = static::where('user_id', $userId);

        if ($coursId !== null) {
            $query->whereHas('granule', function ($q) use ($coursId) {
                $q->where('cours_id_cached', $coursId);
            });
        }

        return $query->pluck('granule_id')->toArray();
    }
}
