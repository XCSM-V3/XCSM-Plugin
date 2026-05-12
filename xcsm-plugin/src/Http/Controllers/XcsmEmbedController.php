<?php

declare(strict_types=1);

namespace Xcsm\EnricherPlugin\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Xcsm\EnricherPlugin\Models\XcsmCours;
use Xcsm\EnricherPlugin\Models\XcsmGranule;
use Xcsm\EnricherPlugin\Models\XcsmProgression;

/**
 * XcsmEmbedController
 *
 * Controller supplementaire pour les endpoints necessaires
 * au fonctionnement de l'iFrame XCSM dans Moodle-Client.
 *
 * Responsabilites :
 *  - Fournir le contexte Moodle a l'iFrame (informations cours, etudiant)
 *  - Servir les granules individuels en JSON (lecture offline AJAX)
 *  - Retourner les granules vus par l'etudiant (initialisation Alpine.js)
 *  - Endpoint de verification de sante (health check depuis l'iFrame)
 *
 * Note d'architecture :
 *  Ce controller est separe de XcsmController pour respecter le
 *  principe de responsabilite unique (SRP). XcsmController gere l'IHM web
 *  et les webhooks, ce controller gere l'interface avec l'iFrame.
 */
class XcsmEmbedController extends Controller
{
    // =========================================================================
    // CONTEXTE MOODLE (fourni a l'iFrame XCSM Next.js)
    // =========================================================================

    /**
     * context()
     *
     * Retourne le contexte Moodle pour un cours specifique.
     * Appele par l'iFrame XCSM Next.js apres reception de XCSM_READY.
     *
     * Route : GET /api/xcsm/embed/context/{moodleCourseId}
     *
     * Reponse JSON :
     * {
     *   "moodle_course_id": 42,
     *   "user": { "id": 5, "name": "Jean Dupont", "role": "enseignant" },
     *   "xcsm_cours": { "remote_id": "uuid", "statut": "synced", ... } | null,
     *   "csrf_token": "..."
     * }
     *
     * @param  int          $moodleCourseId
     * @return JsonResponse
     */
    public function context(int $moodleCourseId): JsonResponse
    {
        $user       = Auth::user();
        $xcsmCours  = XcsmCours::forMoodleCourse($moodleCourseId)->first();

        return response()->json([
            'moodle_course_id' => $moodleCourseId,
            'user' => [
                'id'    => $user?->id,
                'name'  => $user?->name,
                'email' => $user?->email,
                'role'  => $this->getUserRole($user),
            ],
            'xcsm_cours' => $xcsmCours ? [
                'remote_id'       => $xcsmCours->remote_id,
                'titre'           => $xcsmCours->titre,
                'statut'          => $xcsmCours->statut,
                'last_synced_at'  => $xcsmCours->last_synced_at?->toISOString(),
                'total_granules'  => XcsmGranule::wherePourCours($xcsmCours->id)->count(),
            ] : null,
            'csrf_token'    => csrf_token(),
            'trigger_sync_url' => route('xcsm.api.trigger-sync'),
            'progression_url'  => route('xcsm.progression'),
        ]);
    }

    // =========================================================================
    // GRANULES EN JSON (lecture unitaire par AJAX)
    // =========================================================================

    /**
     * granule()
     *
     * Retourne le contenu HTML d'un granule specifique en JSON.
     * Utilise par l'iFrame pour la navigation granule-par-granule sans rechargement.
     *
     * Route : GET /api/xcsm/embed/granule/{granuleId}
     *
     * @param  string       $granuleId  UUID du granule (xcsm_granules.id)
     * @return JsonResponse
     */
    public function granule(string $granuleId): JsonResponse
    {
        $granule = XcsmGranule::with('sousSection.section.chapitre.partie.cours')
            ->findOrFail($granuleId);

        return response()->json([
            'id'             => $granule->id,
            'remote_id'      => $granule->remote_id,
            'titre'          => $granule->titre,
            'type_contenu'   => $granule->type_contenu,
            'contenu_html'   => $granule->contenu_html,
            'ordre'          => $granule->ordre,
            'source_pdf_page' => $granule->source_pdf_page,
            'breadcrumb' => [
                'cours'       => $granule->sousSection->section->chapitre->partie->cours->titre ?? null,
                'partie'      => $granule->sousSection->section->chapitre->partie->titre ?? null,
                'chapitre'    => $granule->sousSection->section->chapitre->titre ?? null,
                'section'     => $granule->sousSection->section->titre ?? null,
                'sous_section' => $granule->sousSection->titre ?? null,
            ],
        ]);
    }

    // =========================================================================
    // PROGRESSION ETUDIANT (lecture des granules deja vus)
    // =========================================================================

    /**
     * progressionEtudiant()
     *
     * Retourne la liste des granules vus par l'etudiant courant pour un cours.
     * Utilise par Alpine.js pour initialiser l'etat 'vu' de chaque granule.
     *
     * Route : GET /api/xcsm/embed/progression/{xcsmCoursId}
     *
     * @param  string       $xcsmCoursId  UUID du cours XCSM
     * @return JsonResponse
     */
    public function progressionEtudiant(string $xcsmCoursId): JsonResponse
    {
        $cours = XcsmCours::where('remote_id', $xcsmCoursId)->firstOrFail();
        $userId = Auth::id();

        $granulesVus = XcsmProgression::granulesVusPourUser($userId, $cours->id);
        $totalGranules = XcsmGranule::wherePourCours($cours->id)->count();

        return response()->json([
            'granules_vus'      => $granulesVus,
            'total_vus'         => count($granulesVus),
            'total_granules'    => $totalGranules,
            'progression_pct'   => $totalGranules > 0
                ? round((count($granulesVus) / $totalGranules) * 100, 1)
                : 0.0,
        ]);
    }

    // =========================================================================
    // HEALTH CHECK
    // =========================================================================

    /**
     * healthCheck()
     *
     * Endpoint de verification de sante du plugin.
     * Appele par l'iFrame XCSM pour verifier que Moodle-Client est joignable.
     *
     * Route : GET /api/xcsm/embed/health
     *
     * @return JsonResponse
     */
    public function healthCheck(): JsonResponse
    {
        return response()->json([
            'status'       => 'ok',
            'plugin'       => 'xcsm/enricher-plugin',
            'version'      => '1.0.0',
            'time'         => now()->toISOString(),
            'db_connected' => $this->checkDbConnection(),
        ]);
    }

    // =========================================================================
    // METHODES PRIVEES
    // =========================================================================

    /**
     * getUserRole()
     *
     * Determine le role de l'utilisateur dans le contexte XCSM.
     * Adapte selon le systeme de roles de Moodle-Client.
     *
     * @param  mixed  $user
     * @return string  'enseignant' | 'etudiant' | 'admin' | 'invite'
     */
    private function getUserRole(mixed $user): string
    {
        if (!$user) return 'invite';

        // Adapter selon le systeme de roles de Moodle-Client
        // (ex: spatie/laravel-permission, Bouncer, ou roles custom)
        if (method_exists($user, 'hasRole')) {
            if ($user->hasRole('admin'))       return 'admin';
            if ($user->hasRole('enseignant'))  return 'enseignant';
            if ($user->hasRole('teacher'))     return 'enseignant';
        }

        // Fallback : verifier par attribut
        if (isset($user->role)) {
            return in_array($user->role, ['admin', 'enseignant', 'teacher'])
                ? $user->role
                : 'etudiant';
        }

        return 'etudiant';
    }

    /**
     * checkDbConnection()
     *
     * Verifie que la connexion MySQL est active.
     *
     * @return bool
     */
    private function checkDbConnection(): bool
    {
        try {
            \Illuminate\Support\Facades\DB::connection()->getPdo();
            return true;
        } catch (\Exception) {
            return false;
        }
    }
}
