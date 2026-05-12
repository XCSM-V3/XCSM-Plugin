<?php

declare(strict_types=1);

namespace Xcsm\EnricherPlugin\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;
use Xcsm\EnricherPlugin\Jobs\SyncCoursFromXcsmJob;
use Xcsm\EnricherPlugin\Services\WebhookVerifier;

/**
 * WebhookController
 *
 * Recoit les webhooks POST envoyes par Django XCSM lors d'evenements
 * metier (publication, modification, suppression d'un cours).
 *
 * Securite :
 *  - Verification obligatoire de la signature HMAC-SHA256 sur chaque requete.
 *  - Un webhook sans signature valide retourne 401 et est ignore.
 *  - Tolerance anti-replay de 5 minutes sur le timestamp.
 *
 * Architecture "fire-and-forget" :
 *  Le controlleur retourne 202 Accepted IMMEDIATEMENT (< 300ms)
 *  et delogue le travail lourd (sync en base) vers la queue asynchrone.
 *  Cela evite de bloquer Django en attente de la fin de la sync.
 *
 * Endpoints enregistres dans routes/xcsm.php :
 *  POST /xcsm/webhook/publish   -> handlePublish()
 *  POST /xcsm/webhook/update    -> handleUpdate()
 *  POST /xcsm/webhook/delete    -> handleDelete()
 *
 * Format du payload attendu :
 *  {
 *      "cours_id"        : "uuid-du-cours-xcsm",
 *      "moodle_course_id": 42,            // optionnel
 *      "event_type"      : "publish",
 *      "timestamp"       : 1700000000
 *  }
 */
class WebhookController extends Controller
{
    public function __construct(
        private readonly WebhookVerifier $verifier,
    ) {}

    // =========================================================================
    // Endpoint : Publication d'un cours
    // =========================================================================

    /**
     * Traite l'evenement "publish" : le professeur a publie un cours dans XCSM.
     * Declenche une synchronisation complete du cours dans la base locale.
     *
     * Route : POST /xcsm/webhook/publish
     *
     * @param  Request $request
     * @return JsonResponse  202 si ok, 401 si signature invalide, 422 si payload invalide
     */
    public function handlePublish(Request $request): JsonResponse
    {
        if (! $this->verifyOrFail($request)) {
            return $this->unauthorizedResponse();
        }

        $payload = $request->json()->all();

        if (empty($payload['cours_id'])) {
            return response()->json(['error' => "Champ 'cours_id' manquant."], 422);
        }

        $xcsmCoursId    = $payload['cours_id'];
        $moodleCourseId = $payload['moodle_course_id'] ?? null;

        Log::channel('xcsm')->info(
            "[Webhook] Evenement 'publish' recu pour cours='{$xcsmCoursId}'"
        );

        // Dispatch du Job asynchrone sur la queue 'xcsm'
        SyncCoursFromXcsmJob::dispatch($xcsmCoursId, $moodleCourseId);

        return response()->json([
            'status'  => 'accepted',
            'message' => "Synchronisation du cours '{$xcsmCoursId}' planifiee.",
        ], 202);
    }

    // =========================================================================
    // Endpoint : Mise a jour d'un cours
    // =========================================================================

    /**
     * Traite l'evenement "update" : un cours a ete modifie dans XCSM.
     * Declenche une re-synchronisation complete (meme logique que publish).
     *
     * Route : POST /xcsm/webhook/update
     */
    public function handleUpdate(Request $request): JsonResponse
    {
        // La logique de mise a jour est identique a celle de publication :
        // SyncManager::syncCours() fait une suppression puis re-insertion.
        return $this->handlePublish($request);
    }

    // =========================================================================
    // Endpoint : Suppression d'un cours
    // =========================================================================

    /**
     * Traite l'evenement "delete" : un cours a ete supprime dans XCSM.
     * Supprime immediatement le cours et sa hierarchie de la base locale.
     *
     * Note : la suppression est synchrone (rapide, juste un DELETE SQL)
     * et n'a pas besoin de passer par la queue.
     *
     * Route : POST /xcsm/webhook/delete
     */
    public function handleDelete(Request $request): JsonResponse
    {
        if (! $this->verifyOrFail($request)) {
            return $this->unauthorizedResponse();
        }

        $payload = $request->json()->all();

        if (empty($payload['cours_id'])) {
            return response()->json(['error' => "Champ 'cours_id' manquant."], 422);
        }

        $xcsmCoursId = $payload['cours_id'];

        Log::channel('xcsm')->info(
            "[Webhook] Evenement 'delete' recu pour cours='{$xcsmCoursId}'"
        );

        // Suppression synchrone (rapide)
        app(\Xcsm\EnricherPlugin\Services\SyncManager::class)->deleteCours($xcsmCoursId);

        return response()->json([
            'status'  => 'deleted',
            'message' => "Cours '{$xcsmCoursId}' supprime de la base locale.",
        ], 200);
    }

    // =========================================================================
    // Methodes privees
    // =========================================================================

    /**
     * Verifie la signature du webhook.
     * Retourne true si valide, false sinon.
     * Logue un avertissement en cas d'echec.
     */
    private function verifyOrFail(Request $request): bool
    {
        $valid = $this->verifier->verify($request);

        if (! $valid) {
            Log::channel('xcsm')->warning(
                "[Webhook] Signature HMAC invalide depuis IP=" . $request->ip()
            );
        }

        return $valid;
    }

    /**
     * Reponse 401 standardisee pour signature invalide.
     */
    private function unauthorizedResponse(): JsonResponse
    {
        return response()->json([
            'error' => 'Signature webhook invalide ou expiree.',
        ], 401);
    }
}
