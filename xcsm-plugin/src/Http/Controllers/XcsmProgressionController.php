<?php

declare(strict_types=1);

namespace Xcsm\EnricherPlugin\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Xcsm\EnricherPlugin\Models\XcsmGranule;
use Xcsm\EnricherPlugin\Models\XcsmProgression;

/**
 * XcsmProgressionController
 *
 * Gere le suivi de progression des etudiants granule par granule.
 *
 * Routes :
 *  POST /xcsm/progression             -> store()   (marquer un granule comme consulte)
 *  GET  /xcsm/progression/{cours_id}  -> show()    (progression d'un etudiant sur un cours)
 *
 * Mode Offline-First :
 *  Le composant Blade reader.blade.php appelle POST /xcsm/progression
 *  en fire-and-forget (fetch + .catch() vide). Si l'etudiant est offline,
 *  l'appel echoue silencieusement et localStorage conserve l'etat local.
 *  A la reconnexion, le composant Alpine.js repercute les consultations
 *  manquantes en envoyant les granule_ids stockes en localStorage.
 */
class XcsmProgressionController extends Controller
{
    // =========================================================================
    // POST /xcsm/progression
    // =========================================================================

    /**
     * Enregistre la consultation d'un granule par l'etudiant connecte.
     *
     * Idempotent : une double consultation du meme granule ne cree pas
     * de doublon (updateOrCreate sur [user_id, granule_id]).
     *
     * @param  Request $request
     *         Body JSON : { "granule_id": "uuid-ou-entier" }
     * @return JsonResponse  201 si cree, 200 si deja existant
     */
    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'granule_id' => 'required',
        ]);

        $granuleId = $request->input('granule_id');
        $userId    = Auth::id();

        if (! $userId) {
            return response()->json(['error' => 'Non authentifie.'], 401);
        }

        // Verification que le granule existe bien dans la base locale
        $granuleExists = XcsmGranule::where('id', $granuleId)
                           ->orWhere('remote_id', $granuleId)
                           ->exists();

        if (! $granuleExists) {
            // On accepte quand meme (granule peut etre en cours de sync)
            return response()->json(['status' => 'ignored', 'reason' => 'granule_not_found'], 202);
        }

        [$progression, $created] = [
            XcsmProgression::updateOrCreate(
                [
                    'user_id'   => $userId,
                    'granule_id'=> $granuleId,
                ],
                [
                    'date_consultation' => now(),
                    'nb_consultations'  => \DB::raw('nb_consultations + 1'),
                ]
            ),
            false
        ];

        return response()->json([
            'status'  => $created ? 'created' : 'updated',
            'granule_id' => $granuleId,
        ], $created ? 201 : 200);
    }

    // =========================================================================
    // GET /xcsm/progression/{xcsmCoursId}
    // =========================================================================

    /**
     * Retourne le pourcentage de progression d'un etudiant sur un cours.
     *
     * Calcul :
     *   pourcentage = (granules consultes / total granules du cours) * 100
     *
     * Utilisee par le badge de progression dans le Blade Lecteur.
     *
     * @param  string $xcsmCoursId  UUID du cours XCSM (remote_id)
     * @return JsonResponse
     *   {
     *     "total"     : 42,
     *     "consultes" : 17,
     *     "pourcentage": 40.5,
     *     "granule_ids_consultes": ["uuid1", "uuid2", ...]
     *   }
     */
    public function show(Request $request, string $xcsmCoursId): JsonResponse
    {
        $userId = Auth::id();

        if (! $userId) {
            return response()->json(['error' => 'Non authentifie.'], 401);
        }

        // Total des granules du cours
        $totalGranules = XcsmGranule::whereHas('sousSection.section.chapitre.partie.cours', function ($q) use ($xcsmCoursId) {
            $q->where('remote_id', $xcsmCoursId);
        })->count();

        if ($totalGranules === 0) {
            return response()->json([
                'total'       => 0,
                'consultes'   => 0,
                'pourcentage' => 0,
                'granule_ids_consultes' => [],
            ]);
        }

        // Granules consultes par cet etudiant dans ce cours
        $granulesConsultes = XcsmProgression::where('user_id', $userId)
            ->whereHas('granule.sousSection.section.chapitre.partie.cours', function ($q) use ($xcsmCoursId) {
                $q->where('remote_id', $xcsmCoursId);
            })
            ->get();

        $nbConsultes = $granulesConsultes->count();
        $pourcentage = round(($nbConsultes / $totalGranules) * 100, 1);

        return response()->json([
            'total'       => $totalGranules,
            'consultes'   => $nbConsultes,
            'pourcentage' => $pourcentage,
            'granule_ids_consultes' => $granulesConsultes->pluck('granule_id')->toArray(),
        ]);
    }
}
