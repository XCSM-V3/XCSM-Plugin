<?php

declare(strict_types=1);

namespace Xcsm\EnricherPlugin\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * XcsmSection — Niveau 3 de la hierarchie pedagogique XCSM.
 *
 * Hierarchie : XcsmChapitre (1) --> (*) XcsmSection (1) --> (*) XcsmSousSection
 * Table : xcsm_sections
 */
class XcsmSection extends Model
{
    protected $table = 'xcsm_sections';

    protected $fillable = [
        'chapitre_id',
        'remote_id',
        'titre',
        'numero',
    ];

    protected $casts = [
        'numero'      => 'integer',
        'chapitre_id' => 'integer',
    ];

    public function chapitre(): BelongsTo
    {
        return $this->belongsTo(XcsmChapitre::class, 'chapitre_id');
    }

    /** Relation principale (convention Laravel camelCase). */
    public function sousSections(): HasMany
    {
        return $this->hasMany(XcsmSousSection::class, 'section_id')->orderBy('numero');
    }

    /** Alias snake_case pour retrocompatibilite avec les templates v1. */
    public function sous_sections(): HasMany
    {
        return $this->sousSections();
    }
}
