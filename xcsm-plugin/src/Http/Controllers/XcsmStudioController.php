<?php

declare(strict_types=1);

namespace Xcsm\EnricherPlugin\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;
use Xcsm\EnricherPlugin\Jobs\SyncCoursFromXcsmJob;
use Xcsm\EnricherPlugin\Models\XcsmCours;
use Xcsm\EnricherPlugin\Services\SyncManager;
use Xcsm\EnricherPlugin\Services\XcsmIFrameService;

/**
 * XcsmStudioController
 *
 * Gere les routes liees a l'interface XCSM Studio (cote enseignant).
 *
 * Deux routes principales :
 *
 *  GET  /xcsm-studio/{moodle_course_id?}
 *       Affiche la page Blade contenant l'iFrame Next.js XCSM Studio.
 *       Accessible uniquement aux enseignants.
 *
 *  POST /xcsm/trigger-sync
 *       Declenche manuellement une synchronisation apres qu'un enseignant
 *       a clique "Publier" dans l'iFrame (appel AJAX via postMessage handler).
 *
 *  GET  /xcsm/sync-status/{cours_id}
 *       Retourne le statut JSON de la sync d'un cours (pour polling Ajax).
 */
class XcsmStudioController extends Controller
{
    public function __construct(
        private readonly SyncManager $syncManager,
        private readonly XcsmIFrameService $iframeService,
    ) {}

    // =========================================================================
    // GET /xcsm-studio/{moodle_course_id?}
    // =========================================================================

    /**
     * Affiche la page Studio XCSM (iFrame Next.js) pour les enseignants.
     *
     * L'URL iFrame est generee via XcsmIFrameService avec un JWT court-terme
     * (15 min, HS256) conforme EF-01 / ENF-07. Les headers de securite CSP,
     * X-Frame-Options, CORS sont appliques par le middleware ApplyIFrameSecurityHeaders.
     *
     * @param  Request $request
     * @param  int|null $moodleCourseId  ID du cours dans Moodle-Client
     */
    public function studio(Request $request, ?int $moodleCourseId = null)
    {
        $moodleCourseId = $moodleCourseId
            ?? (int) $request->query('moodle_course_id', 0);

        $xcsmCours  = XcsmCours::where('moodle_course_id', $moodleCourseId)->first();

        // Generer l'URL iFrame securisee avec JWT (EF-01, ENF-07)
        $iframeData = $this->iframeService->generateIFrameUrl(
            moodleCourseId: $moodleCourseId,
            xcsmCoursId: $xcsmCours?->remote_id,
            additionalParams: [
                'moodle_origin' => $request->getSchemeAndHttpHost(),
            ],
        );

        return view('xcsm::xcsm.studio', [
            'moodleCourseId'  => $moodleCourseId,
            'xcsmCours'       => $xcsmCours,
            'iframeUrl'       => $iframeData['url'],
            'xcsmFrontendUrl' => config('xcsm.frontend_url'),
            'syncStatut'      => $xcsmCours?->statut ?? 'not_synced',
        ]);
    }

    // =========================================================================
    // POST /xcsm/trigger-sync
    // =========================================================================

    /**
     * Declenche une synchronisation asynchrone depuis le handler postMessage.
     *
     * Appele en AJAX par le JavaScript de cours-embed.blade.php quand
     * l'enseignant clique "Publier" dans l'iFrame Next.js :
     *
     *   case 'XCSM_PUBLISH_SUCCESS':
     *     fetch('/xcsm/trigger-sync', { method: 'POST', body: JSON.stringify({...}) })
     *
     * Retourne 202 immediatement (fire-and-forget).
     */
    public function triggerSync(Request $request): JsonResponse
    {
        $request->validate([
            'xcsm_cours_id'   => 'required|uuid',
            'moodle_course_id'=> 'required|integer',
        ]);

        $xcsmCoursId    = $request->input('xcsm_cours_id');
        $moodleCourseId = (int) $request->input('moodle_course_id');

        Log::channel('xcsm')->info(
            "[Studio] Sync manuelle declenchee par enseignant : cours='{$xcsmCoursId}'"
        );

        SyncCoursFromXcsmJob::dispatch($xcsmCoursId, $moodleCourseId);

        return response()->json([
            'status'  => 'accepted',
            'message' => 'Synchronisation planifiee.',
        ], 202);
    }

    // =========================================================================
    // GET /xcsm/sync-status/{cours_id}
    // =========================================================================

    /**
     * Retourne le statut de synchronisation d'un cours au format JSON.
     *
     * Utilise par le polling JavaScript de l'interface enseignant
     * pour mettre a jour le badge de statut en temps reel.
     *
     * Reponse :
     *   { "statut": "synced|syncing|error|not_synced", "last_synced_at": "ISO8601" }
     */
    public function syncStatus(Request $request, string $xcsmCoursId): JsonResponse
    {
        $statut = $this->syncManager->getStatut($xcsmCoursId);

        return response()->json($statut);
    }
}
