<?php

declare(strict_types=1);

namespace Xcsm\EnricherPlugin\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * XcsmPartie — Niveau 1 de la hierarchie pedagogique XCSM.
 *
 * Hierarchie : XcsmCours (1) --> (*) XcsmPartie (1) --> (*) XcsmChapitre
 * Table : xcsm_parties
 */
class XcsmPartie extends Model
{
    protected $table = 'xcsm_parties';

    protected $fillable = [
        'cours_id',
        'remote_id',
        'titre',
        'numero',
    ];

    protected $casts = [
        'numero'   => 'integer',
        'cours_id' => 'integer',
    ];

    public function cours(): BelongsTo
    {
        return $this->belongsTo(XcsmCours::class, 'cours_id');
    }

    public function chapitres(): HasMany
    {
        return $this->hasMany(XcsmChapitre::class, 'partie_id')->orderBy('numero');
    }
}
