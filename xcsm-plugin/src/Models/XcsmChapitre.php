<?php

declare(strict_types=1);

namespace Xcsm\EnricherPlugin\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * XcsmChapitre — Niveau 2 de la hierarchie pedagogique XCSM.
 *
 * Hierarchie : XcsmPartie (1) --> (*) XcsmChapitre (1) --> (*) XcsmSection
 * Table : xcsm_chapitres
 */
class XcsmChapitre extends Model
{
    protected $table = 'xcsm_chapitres';

    protected $fillable = [
        'partie_id',
        'remote_id',
        'titre',
        'numero',
    ];

    protected $casts = [
        'numero'    => 'integer',
        'partie_id' => 'integer',
    ];

    public function partie(): BelongsTo
    {
        return $this->belongsTo(XcsmPartie::class, 'partie_id');
    }

    public function sections(): HasMany
    {
        return $this->hasMany(XcsmSection::class, 'chapitre_id')->orderBy('numero');
    }
}
