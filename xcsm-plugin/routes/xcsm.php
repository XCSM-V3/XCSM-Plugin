<?php

/**
 * Routes du plugin XCSM Enricher.
 *
 * Organisation en groupes fonctionnels :
 *  1. Webhooks  : reception des notifications HMAC depuis Django
 *  2. Studio    : interface enseignant (iFrame Next.js)
 *  3. Reader    : lecteur offline etudiant
 *  4. Embed     : endpoints API pour l'iFrame XCSM Next.js
 *  5. Recherche : recherche FULLTEXT offline
 *  6. Progression : suivi de consultation des granules
 *  7. Admin     : dashboard de monitoring
 *  8. API       : endpoints de synchronisation
 */

use Illuminate\Support\Facades\Route;
use Xcsm\EnricherPlugin\Http\Controllers\WebhookController;
use Xcsm\EnricherPlugin\Http\Controllers\XcsmStudioController;
use Xcsm\EnricherPlugin\Http\Controllers\XcsmReaderController;
use Xcsm\EnricherPlugin\Http\Controllers\XcsmEmbedController;
use Xcsm\EnricherPlugin\Http\Controllers\XcsmSearchController;
use Xcsm\EnricherPlugin\Http\Controllers\XcsmProgressionController;
use Xcsm\EnricherPlugin\Http\Controllers\XcsmAdminController;

$prefix = config('xcsm.route_prefix', 'xcsm');

// =============================================================================
// 1. WEBHOOKS — Pas d'auth Laravel, verification HMAC dans le controller
// =============================================================================

Route::prefix($prefix . '/webhook')
    ->middleware(['api'])
    ->group(function () {
        Route::post('/publish', [WebhookController::class, 'handlePublish'])
            ->name('xcsm.webhook.publish');

        Route::post('/update', [WebhookController::class, 'handleUpdate'])
            ->name('xcsm.webhook.update');

        Route::post('/delete', [WebhookController::class, 'handleDelete'])
            ->name('xcsm.webhook.delete');
    });

// =============================================================================
// 2. STUDIO — Interface enseignant (requiert authentification)
// =============================================================================

Route::prefix($prefix)
    ->middleware(['web', 'auth'])
    ->group(function () {
        // Affichage de l'iFrame Studio
        Route::get('/studio/{moodleCourseId}', [XcsmStudioController::class, 'studio'])
            ->name('xcsm.studio.show')
            ->where('moodleCourseId', '[0-9]+');

        // Declenchement de la sync depuis l'IHM (postMessage handler)
        Route::post('/trigger-sync', [XcsmStudioController::class, 'triggerSync'])
            ->name('xcsm.api.trigger-sync');

        // Statut de sync (polling AJAX)
        Route::get('/sync-status/{xcsmCoursId}', [XcsmStudioController::class, 'syncStatus'])
            ->name('xcsm.sync-status');
    });

// =============================================================================
// 3. READER — Lecteur offline etudiant (requiert authentification)
// =============================================================================

Route::prefix($prefix . '/reader')
    ->middleware(['web', 'auth'])
    ->group(function () {
        // Page principale du lecteur
        Route::get('/cours/{xcsmCoursId}', [XcsmReaderController::class, 'show'])
            ->name('xcsm.reader.cours.show');

        // Chargement AJAX d'un granule individuel
        Route::get('/cours/{xcsmCoursId}/granule/{granuleId}', [XcsmReaderController::class, 'granule'])
            ->name('xcsm.reader.cours.granule');
    });

// =============================================================================
// 4. EMBED — Endpoints API pour l'iFrame XCSM Next.js
// =============================================================================

Route::prefix('api/' . $prefix . '/embed')
    ->middleware(['api', 'auth:sanctum'])
    ->group(function () {
        // Contexte Moodle pour l'iFrame
        Route::get('/context/{moodleCourseId}', [XcsmEmbedController::class, 'context'])
            ->name('xcsm.embed.context')
            ->where('moodleCourseId', '[0-9]+');

        // Granule individuel en JSON (lecture AJAX)
        Route::get('/granule/{granuleId}', [XcsmEmbedController::class, 'granule'])
            ->name('xcsm.embed.granule');

        // Progression etudiant (pour initialiser Alpine.js)
        Route::get('/progression/{xcsmCoursId}', [XcsmEmbedController::class, 'progressionEtudiant'])
            ->name('xcsm.embed.progression');

        // Health check
        Route::get('/health', [XcsmEmbedController::class, 'healthCheck'])
            ->name('xcsm.embed.health')
            ->withoutMiddleware(['auth:sanctum']);
    });

// =============================================================================
// 5. RECHERCHE — FULLTEXT offline
// =============================================================================

Route::prefix($prefix)
    ->middleware(['web', 'auth'])
    ->group(function () {
        // Page de recherche Blade
        Route::get('/recherche', [XcsmSearchController::class, 'search'])
            ->name('xcsm.recherche');

        // Endpoint JSON pour la recherche AJAX
        Route::get('/api/recherche', [XcsmSearchController::class, 'apiSearch'])
            ->name('xcsm.api.recherche');
    });

// =============================================================================
// 6. PROGRESSION — Suivi etudiant
// =============================================================================

Route::prefix($prefix . '/progression')
    ->middleware(['web', 'auth'])
    ->group(function () {
        // Enregistrer la consultation d'un granule
        Route::post('/', [XcsmProgressionController::class, 'store'])
            ->name('xcsm.progression');

        // Progression d'un etudiant sur un cours
        Route::get('/{xcsmCoursId}', [XcsmProgressionController::class, 'show'])
            ->name('xcsm.progression.show');
    });

// =============================================================================
// 7. ADMIN — Dashboard de monitoring
// =============================================================================

Route::prefix($prefix . '/admin')
    ->middleware(['web', 'auth'])
    ->group(function () {
        // Dashboard
        Route::get('/dashboard', [XcsmAdminController::class, 'dashboard'])
            ->name('xcsm.admin.dashboard');

        // Re-synchronisation manuelle
        Route::post('/sync/{xcsmCoursId}', [XcsmAdminController::class, 'manualSync'])
            ->name('xcsm.admin.sync');

        // Statut de l'API XCSM
        Route::get('/api-status', [XcsmAdminController::class, 'apiStatus'])
            ->name('xcsm.admin.api-status');

        // Purge d'un cours
        Route::delete('/cours/{xcsmCoursId}', [XcsmAdminController::class, 'purge'])
            ->name('xcsm.admin.purge');
    });

// =============================================================================
// 8. API — Synchronisation (endpoints legacy v1 pour retrocompatibilite)
// =============================================================================

Route::prefix('api/' . $prefix)
    ->middleware(['api', 'auth:sanctum'])
    ->group(function () {
        // Sync-status (format v1)
        Route::get('/sync-status/{xcsmCoursId}', [XcsmStudioController::class, 'syncStatus'])
            ->name('xcsm.api.sync-status');
    });
