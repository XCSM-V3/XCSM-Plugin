<?php

declare(strict_types=1);

namespace Xcsm\EnricherPlugin\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * XcsmCours — Modele Eloquent representant un cours XCSM synchronise.
 *
 * Racine de la hierarchie 4 niveaux :
 *   Cours → Parties → Chapitres → Sections → SousSections → Granules
 *
 * Correspond a l'entite Cours du modele Django XCSM.
 * Table : xcsm_cours
 *
 * @property int              $id
 * @property string           $remote_id          UUID du cours dans XCSM (Django)
 * @property int|null         $moodle_course_id   ID du cours dans Moodle-Client
 * @property string           $titre
 * @property string|null      $description
 * @property string|null      $matiere_code       Code de la matiere XCSM
 * @property string|null      $enseignant_uuid    UUID de l'enseignant dans XCSM
 * @property bool             $est_publie
 * @property string           $statut             not_synced | syncing | synced | error
 * @property string|null      $error_reason       Message d'erreur si statut = error
 * @property \Carbon\Carbon|null $last_synced_at
 * @property \Carbon\Carbon   $created_at
 * @property \Carbon\Carbon   $updated_at
 */
class XcsmCours extends Model
{
    protected $table = 'xcsm_cours';

    protected $fillable = [
        'remote_id',
        'moodle_course_id',
        'titre',
        'description',
        'matiere_code',
        'enseignant_uuid',
        'est_publie',
        'statut',
        'error_reason',
        'last_synced_at',
    ];

    protected $casts = [
        'est_publie'       => 'boolean',
        'moodle_course_id' => 'integer',
        'last_synced_at'   => 'datetime',
    ];

    // =========================================================================
    // RELATIONS ELOQUENT
    // =========================================================================

    /** Un cours contient plusieurs Parties (niveau 1 de la hierarchie). */
    public function parties(): HasMany
    {
        return $this->hasMany(XcsmPartie::class, 'cours_id')->orderBy('numero');
    }

    /** Un cours contient plusieurs documents sources (PDF/DOCX). */
    public function documents(): HasMany
    {
        return $this->hasMany(XcsmDocument::class, 'xcsm_cours_id');
    }

    /**
     * Acces direct aux granules via le champ denormalise cours_id_cached.
     * Utilisé pour les comptages rapides (dashboard admin).
     */
    public function granules(): HasMany
    {
        return $this->hasMany(XcsmGranule::class, 'cours_id_cached');
    }

    // =========================================================================
    // METHODES METIER
    // =========================================================================

    /**
     * Retourne tous les granules du cours dans l'ordre de lecture,
     * avec eager loading de toute la hierarchie pour eviter N+1.
     *
     * @return \Illuminate\Support\Collection<XcsmGranule>
     */
    public function allGranulesFlat(): \Illuminate\Support\Collection
    {
        return XcsmGranule::whereHas(
            'sousSection.section.chapitre.partie',
            fn ($q) => $q->where('cours_id', $this->id)
        )
        ->with(['sousSection.section.chapitre.partie'])
        ->join('xcsm_sous_sections as ss', 'xcsm_granules.sous_section_id', '=', 'ss.id')
        ->join('xcsm_sections as sec', 'ss.section_id', '=', 'sec.id')
        ->join('xcsm_chapitres as ch', 'sec.chapitre_id', '=', 'ch.id')
        ->join('xcsm_parties as p', 'ch.partie_id', '=', 'p.id')
        ->orderBy('p.numero')
        ->orderBy('ch.numero')
        ->orderBy('sec.numero')
        ->orderBy('ss.numero')
        ->orderBy('xcsm_granules.ordre')
        ->select('xcsm_granules.*')
        ->get();
    }

    /** Indique si le cours est disponible offline (statut = synced). */
    public function isOfflineReady(): bool
    {
        return $this->statut === 'synced';
    }

    /**
     * Determine si le cours est perime (last_synced_at trop ancien).
     *
     * @param  int  $maxAgeMinutes  Age maximum acceptable en minutes
     * @return bool
     */
    public function isStale(int $maxAgeMinutes = 60): bool
    {
        if (!$this->last_synced_at) {
            return true;
        }
        return $this->last_synced_at->diffInMinutes(now()) > $maxAgeMinutes;
    }

    /**
     * Calcule le pourcentage de progression d'un utilisateur dans ce cours.
     *
     * @param  int  $userId  ID de l'utilisateur Moodle
     * @return float         Pourcentage 0.0–100.0
     */
    public function progressionPourUser(int $userId): float
    {
        $totalGranules = XcsmGranule::whereHas(
            'sousSection.section.chapitre.partie',
            fn ($q) => $q->where('cours_id', $this->id)
        )->count();

        if ($totalGranules === 0) {
            return 0.0;
        }

        $vus = XcsmProgression::where('user_id', $userId)
            ->whereIn('granule_id', function ($q) {
                $q->select('xcsm_granules.id')
                    ->from('xcsm_granules')
                    ->join('xcsm_sous_sections as ss', 'xcsm_granules.sous_section_id', '=', 'ss.id')
                    ->join('xcsm_sections as sec', 'ss.section_id', '=', 'sec.id')
                    ->join('xcsm_chapitres as ch', 'sec.chapitre_id', '=', 'ch.id')
                    ->join('xcsm_parties as p', 'ch.partie_id', '=', 'p.id')
                    ->where('p.cours_id', $this->id);
            })
            ->count();

        return round(($vus / $totalGranules) * 100, 1);
    }

    // =========================================================================
    // SCOPES ELOQUENT
    // =========================================================================

    /** Filtre les cours avec statut 'synced' (disponibles offline). */
    public function scopeSynced($query)
    {
        return $query->where('statut', 'synced');
    }

    /** Filtre les cours en erreur de synchronisation. */
    public function scopeError($query)
    {
        return $query->where('statut', 'error');
    }

    /** Filtre par ID de cours Moodle. */
    public function scopeForMoodleCourse($query, int $moodleCourseId)
    {
        return $query->where('moodle_course_id', $moodleCourseId);
    }
}
