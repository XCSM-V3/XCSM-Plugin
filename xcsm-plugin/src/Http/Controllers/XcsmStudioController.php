<?php

declare(strict_types=1);

namespace Xcsm\EnricherPlugin\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;
use Xcsm\EnricherPlugin\Jobs\SyncCoursFromXcsmJob;
use Xcsm\EnricherPlugin\Models\XcsmCours;
use Xcsm\EnricherPlugin\Services\SyncManager;

/**
 * XcsmStudioController
 *
 * Gere les routes liees a l'interface XCSM Studio (cote enseignant).
 *
 * Deux routes principales :
 *
 *  GET  /xcsm/studio/{moodle_course_id}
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
    ) {}

    // =========================================================================
    // GET /xcsm/studio/{moodle_course_id}
    // =========================================================================

    /**
     * Affiche la page Studio XCSM (iFrame Next.js) pour les enseignants.
     *
     * L'iFrame est chargee avec :
     *  - L'URL du frontend XCSM (Next.js)
     *  - Le token d'API statique (Bearer)
     *  - Le moodle_course_id pour le mapping Django <-> Moodle
     *
     * Si un cours XCSM est deja associe a ce cours Moodle,
     * l'iFrame ouvre directement l'editeur de ce cours.
     *
     * @param  Request $request
     * @param  int     $moodleCourseId  ID du cours dans Moodle-Client
     */
    public function studio(Request $request, int $moodleCourseId)
    {
        // Recuperation du cours XCSM associe (peut etre null si pas encore cree)
        $xcsmCours = XcsmCours::where('moodle_course_id', $moodleCourseId)->first();

        $xcsmCoursId = $xcsmCours?->remote_id;

        // Construction de l'URL de l'iFrame
        $frontendUrl = config('xcsm.frontend_url');
        $token       = config('xcsm.api_token');

        if ($xcsmCoursId) {
            // Mode edition : ouvrir un cours existant
            $iframeUrl = "{$frontendUrl}/embed/cours/{$xcsmCoursId}/edit"
                       . "?token=" . urlencode($token)
                       . "&moodle_course_id={$moodleCourseId}";
        } else {
            // Mode creation : creer un nouveau cours
            $iframeUrl = "{$frontendUrl}/embed/cours/create"
                       . "?token=" . urlencode($token)
                       . "&moodle_course_id={$moodleCourseId}";
        }

        return view('xcsm::xcsm.studio', [
            'moodleCourseId' => $moodleCourseId,
            'xcsmCours'      => $xcsmCours,
            'iframeUrl'      => $iframeUrl,
            'syncStatut'     => $xcsmCours?->statut ?? 'not_synced',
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
