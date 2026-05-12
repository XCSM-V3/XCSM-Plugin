<?php

declare(strict_types=1);

namespace Xcsm\EnricherPlugin\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * XcsmGranule — Unite atomique de contenu XCSM.
 *
 * Le contenu HTML est denormalise depuis MongoDB lors de la synchronisation
 * et stocke directement dans MySQL (contenu_html LONGTEXT).
 * Ce principe est le coeur de l'architecture Offline-First.
 *
 * Table : xcsm_granules
 *
 * @property int         $id
 * @property int         $sous_section_id     FK vers xcsm_sous_sections
 * @property int|null    $cours_id_cached     FK denormalisee vers xcsm_cours
 * @property string      $remote_id           UUID du granule dans Django XCSM
 * @property string|null $mongo_contenu_id    ID MongoDB du document de contenu original
 * @property string      $titre               Titre du granule
 * @property string      $contenu_html        HTML purifie (HTMLPurifier) — LONGTEXT
 * @property string      $contenu_texte_brut  Texte brut pour FULLTEXT INDEX
 * @property string      $type_contenu        texte|image|video|exercice
 * @property int|null    $source_pdf_page     Numero de page PDF source
 * @property int         $ordre               Ordre d'affichage dans la sous-section
 */
class XcsmGranule extends Model
{
    protected $table = 'xcsm_granules';

    protected $fillable = [
        'sous_section_id',
        'cours_id_cached',
        'remote_id',
        'mongo_contenu_id',
        'titre',
        'contenu_html',
        'contenu_texte_brut',
        'type_contenu',
        'source_pdf_page',
        'ordre',
    ];

    protected $casts = [
        'sous_section_id' => 'integer',
        'cours_id_cached' => 'integer',
        'source_pdf_page' => 'integer',
        'ordre'           => 'integer',
    ];

    // Cacher le HTML brut dans les serialisations JSON par defaut
    // (trop volumineux pour les listes). Utiliser contenu_html explicitement.
    protected $hidden = ['contenu_html', 'contenu_texte_brut'];

    public function sousSection(): BelongsTo
    {
        return $this->belongsTo(XcsmSousSection::class, 'sous_section_id');
    }

    public function progressions(): HasMany
    {
        return $this->hasMany(XcsmProgression::class, 'granule_id');
    }

    // =========================================================================
    // Scopes
    // =========================================================================

    /**
     * Filtre les granules appartenant a un cours specifique
     * via le champ denormalise cours_id_cached.
     *
     * @param  \Illuminate\Database\Eloquent\Builder $query
     * @param  int $coursId  ID local du cours
     * @return \Illuminate\Database\Eloquent\Builder
     */
    public function scopeWherePourCours($query, int $coursId)
    {
        return $query->where('cours_id_cached', $coursId);
    }
}
