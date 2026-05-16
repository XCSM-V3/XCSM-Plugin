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
use Xcsm\EnricherPlugin\Http\Middleware\ApplyIFrameSecurityHeaders;

$prefix = config('xcsm.route_prefix', 'xcsm');
$guard  = config('xcsm.auth_guard', 'web');
$studioHostPath = trim((string) config('xcsm.studio_host_path', 'xcsm-studio'), '/');

// =============================================================================
// 1. WEBHOOKS — Pas d'auth Laravel, vérification HMAC dans le controller
//               Rate limiting pour protéger contre le flood (ENF-10)
// =============================================================================

Route::prefix($prefix . '/webhook')
    ->middleware(['api', 'throttle:30,1'])
    ->group(function () {
        Route::post('/publish', [WebhookController::class, 'handlePublish'])
            ->name('xcsm.webhook.publish');

        Route::post('/update', [WebhookController::class, 'handleUpdate'])
            ->name('xcsm.webhook.update');

        Route::post('/delete', [WebhookController::class, 'handleDelete'])
            ->name('xcsm.webhook.delete');
    });

// =============================================================================
// 2. STUDIO — Interface enseignant (requiert authentification + sécurité iFrame)
// =============================================================================

Route::middleware(['web', 'auth:' . $guard, ApplyIFrameSecurityHeaders::class])
    ->group(function () use ($studioHostPath) {
        // Affichage de l'iFrame Studio sur une route hote unique et courte.
        Route::get($studioHostPath . '/{moodleCourseId?}', [XcsmStudioController::class, 'studio'])
            ->name('xcsm.studio.show')
            ->where('moodleCourseId', '[0-9]+');
    });

Route::get($prefix, function () use ($studioHostPath) {
    $query = request()->getQueryString();
    $target = '/' . $studioHostPath;

    return redirect()->to($query ? $target . '?' . $query : $target);
})->middleware(['web'])->name('xcsm.home');

Route::prefix($prefix)
    ->middleware(['web', 'auth:' . $guard, ApplyIFrameSecurityHeaders::class])
    ->group(function () {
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
    ->middleware(['web', 'auth:' . $guard])
    ->group(function () {
        // Page principale du lecteur
        Route::get('/cours/{xcsmCoursId}', [XcsmReaderController::class, 'show'])
            ->name('xcsm.reader.cours.show');

        // Chargement AJAX d'un granule individuel
        Route::get('/cours/{xcsmCoursId}/granule/{granuleId}', [XcsmReaderController::class, 'granule'])
            ->name('xcsm.reader.cours.granule');
    });

// =============================================================================
// 4. EMBED — Endpoints API pour l'iFrame XCSM Next.js (rate limiting ENF-10)
// =============================================================================

Route::prefix('api/' . $prefix . '/embed')
    ->middleware(['api', 'auth:sanctum', 'throttle:60,1'])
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

        // Health check (sans auth ni throttle)
        Route::get('/health', [XcsmEmbedController::class, 'healthCheck'])
            ->name('xcsm.embed.health')
            ->withoutMiddleware(['auth:sanctum', 'throttle:60,1']);
    });

// =============================================================================
// 5. RECHERCHE — FULLTEXT offline (rate limiting ENF-10)
// =============================================================================

Route::prefix($prefix)
    ->middleware(['web', 'auth:' . $guard, 'throttle:30,1'])
    ->group(function () {
        Route::get('/recherche', [XcsmSearchController::class, 'search'])
            ->name('xcsm.recherche');

        Route::get('/api/recherche', [XcsmSearchController::class, 'apiSearch'])
            ->name('xcsm.api.recherche');
    });

// =============================================================================
// 6. PROGRESSION — Suivi etudiant (rate limiting ENF-10)
// =============================================================================

Route::prefix($prefix . '/progression')
    ->middleware(['web', 'auth:' . $guard, 'throttle:120,1'])
    ->group(function () {
        Route::post('/', [XcsmProgressionController::class, 'store'])
            ->name('xcsm.progression');

        Route::get('/{xcsmCoursId}', [XcsmProgressionController::class, 'show'])
            ->name('xcsm.progression.show');
    });

// =============================================================================
// 7. ADMIN — Dashboard de monitoring
// =============================================================================

Route::prefix($prefix . '/admin')
    ->middleware(['web', 'auth:' . $guard])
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
