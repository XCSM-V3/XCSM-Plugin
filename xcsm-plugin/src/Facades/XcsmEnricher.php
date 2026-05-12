<?php

declare(strict_types=1);

namespace Xcsm\EnricherPlugin\Facades;

use Illuminate\Support\Facades\Facade;
use Xcsm\EnricherPlugin\Services\SyncManager;

/**
 * XcsmEnricher — Facade Laravel vers SyncManager.
 *
 * Permet un appel simplifie depuis n'importe quel endroit de l'application :
 *
 *   use Xcsm\EnricherPlugin\Facades\XcsmEnricher;
 *
 *   // Synchronisation d'un cours
 *   XcsmEnricher::syncCours('uuid-du-cours', $moodleCourseId);
 *
 *   // Suppression du cache local
 *   XcsmEnricher::deleteCours('uuid-du-cours');
 *
 *   // Statut de synchronisation
 *   $status = XcsmEnricher::getStatut('uuid-du-cours');
 *
 *   // Verification connectivite API
 *   $online = XcsmEnricher::isOnline();
 *
 *   // Marquer un cours en erreur
 *   XcsmEnricher::markCoursError('uuid-du-cours', 'Raison de l erreur');
 *
 * @method static void   syncCours(string $xcsmCoursId, ?int $moodleCourseId = null)
 * @method static void   deleteCours(string $xcsmCoursId)
 * @method static array  getStatut(string $xcsmCoursId)
 * @method static array  getSyncStatus(string $xcsmCoursId)
 * @method static bool   isOnline()
 * @method static void   markCoursError(string $xcsmCoursId, string $reason)
 *
 * @see \Xcsm\EnricherPlugin\Services\SyncManager
 */
class XcsmEnricher extends Facade
{
    /**
     * Retourne la cle de liaison dans le conteneur IoC.
     * Correspond au singleton enregistre dans XcsmServiceProvider::register().
     */
    protected static function getFacadeAccessor(): string
    {
        return SyncManager::class;
    }
}
