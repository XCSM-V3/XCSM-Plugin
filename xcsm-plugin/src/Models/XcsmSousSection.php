<?php

declare(strict_types=1);

namespace Xcsm\EnricherPlugin\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * XcsmSousSection — Niveau 4 de la hierarchie pedagogique XCSM.
 *
 * Hierarchie : XcsmSection (1) --> (*) XcsmSousSection (1) --> (*) XcsmGranule
 * Table : xcsm_sous_sections
 */
class XcsmSousSection extends Model
{
    protected $table = 'xcsm_sous_sections';

    protected $fillable = [
        'section_id',
        'remote_id',
        'titre',
        'numero',
    ];

    protected $casts = [
        'numero'     => 'integer',
        'section_id' => 'integer',
    ];

    public function section(): BelongsTo
    {
        return $this->belongsTo(XcsmSection::class, 'section_id');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany
     */
    public function granules()
    {
        $relation = $this->hasMany(XcsmGranule::class, 'sous_section_id');
        $relation->orderBy('ordre');

        return $relation;
    }
}
