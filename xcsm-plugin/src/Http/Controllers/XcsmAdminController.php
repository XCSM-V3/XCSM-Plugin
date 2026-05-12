<?php

declare(strict_types=1);

namespace Xcsm\EnricherPlugin\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Xcsm\EnricherPlugin\Jobs\SyncCoursFromXcsmJob;
use Xcsm\EnricherPlugin\Models\XcsmCours;
use Xcsm\EnricherPlugin\Models\XcsmGranule;
use Xcsm\EnricherPlugin\Services\SyncManager;

/**
 * XcsmAdminController
 *
 * Panneau d'administration du plugin XCSM pour les administrateurs
 * de Moodle-Client.
 *
 * Routes :
 *  GET  /xcsm/admin/dashboard          -> dashboard()
 *  POST /xcsm/admin/sync/{xcsmCoursId} -> manualSync()
 *  GET  /xcsm/admin/api-status         -> apiStatus()
 *  DELETE /xcsm/admin/cours/{xcsmCoursId} -> purge()
 */
class XcsmAdminController extends Controller
{
    public function __construct(
        private readonly SyncManager $syncManager,
    ) {}

    // =========================================================================
    // GET /xcsm/admin/dashboard
    // =========================================================================

    /**
     * Affiche le tableau de bord d'administration XCSM.
     *
     * Donnees affichees :
     *  - Nombre de cours par statut (synced, syncing, error, not_synced)
     *  - Derniere sync par cours
     *  - Taille totale du cache (nombre de granules, taille HTML)
     *  - Statut de connexion a l'API XCSM
     *  - Jobs en queue (depuis la table jobs Laravel)
     */
    public function dashboard(Request $request)
    {
        // Comptage des cours par statut
        $statutStats = XcsmCours::selectRaw('statut, COUNT(*) as count')
            ->groupBy('statut')
            ->pluck('count', 'statut');

        // Liste des cours avec leur statut pour la table principale
        $cours = XcsmCours::orderBy('last_synced_at', 'desc')
            ->paginate(20);

        // Statistiques du cache
        $cacheStats = [
            'total_granules'   => XcsmGranule::count(),
            'total_cours'      => XcsmCours::count(),
            'taille_html_kb'   => (int) (XcsmGranule::selectRaw('SUM(LENGTH(contenu_html)) as total')->value('total') / 1024),
        ];

        // Jobs en attente dans la queue 'xcsm'
        $jobsEnAttente = DB::table('jobs')
            ->where('queue', 'xcsm')
            ->count();

        // Jobs en echec
        $jobsEchoues = DB::table('failed_jobs')
            ->where('payload', 'like', '%SyncCoursFromXcsmJob%')
            ->count();

        // Statut de l'API XCSM (test de connectivite rapide)
        $apiOnline = $this->syncManager->isOnline();

        return view('xcsm::xcsm.admin-dashboard', [
            'statutStats'   => $statutStats,
            'cours'         => $cours,
            'cacheStats'    => $cacheStats,
            'jobsEnAttente' => $jobsEnAttente,
            'jobsEchoues'   => $jobsEchoues,
            'apiOnline'     => $apiOnline,
        ]);
    }

    // =========================================================================
    // POST /xcsm/admin/sync/{xcsmCoursId}
    // =========================================================================

    /**
     * Declenche une synchronisation manuelle d'un cours specifique.
     * Accessible via le bouton "Resynchroniser" dans le dashboard.
     *
     * @param  string $xcsmCoursId  UUID XCSM du cours a re-synchroniser
     */
    public function manualSync(Request $request, string $xcsmCoursId): JsonResponse
    {
        Log::channel('xcsm')->info(
            "[Admin] Sync manuelle declenchee pour cours='{$xcsmCoursId}' " .
            "par user=" . ($request->user()?->id ?? 'system')
        );

        $moodleCourseId = XcsmCours::where('remote_id', $xcsmCoursId)
            ->value('moodle_course_id');

        SyncCoursFromXcsmJob::dispatch($xcsmCoursId, $moodleCourseId);

        return response()->json([
            'status'  => 'accepted',
            'message' => "Re-synchronisation du cours '{$xcsmCoursId}' planifiee.",
        ], 202);
    }

    // =========================================================================
    // GET /xcsm/admin/api-status
    // =========================================================================

    /**
     * Retourne le statut de connexion a l'API XCSM en JSON.
     * Utilise par le dashboard pour afficher un indicateur temps reel.
     */
    public function apiStatus(): JsonResponse
    {
        $online = $this->syncManager->isOnline();

        return response()->json([
            'online' => $online,
            'api_url'=> config('xcsm.api_url'),
        ]);
    }

    // =========================================================================
    // DELETE /xcsm/admin/cours/{xcsmCoursId}
    // =========================================================================

    /**
     * Supprime un cours et toute sa hierarchie du cache local.
     * Action irreversible — utilisable pour liberer de la place ou
     * corriger une sync corrompue.
     *
     * @param  string $xcsmCoursId
     * @return JsonResponse
     */
    public function purge(Request $request, string $xcsmCoursId): JsonResponse
    {
        $this->syncManager->deleteCours($xcsmCoursId);

        Log::channel('xcsm')->info(
            "[Admin] Purge cours='{$xcsmCoursId}' par user=" . ($request->user()?->id ?? 'system')
        );

        return response()->json([
            'status'  => 'deleted',
            'message' => "Cours '{$xcsmCoursId}' purge du cache local.",
        ]);
    }
}
