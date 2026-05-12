<?php

declare(strict_types=1);

namespace Xcsm\EnricherPlugin\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Xcsm\EnricherPlugin\Models\XcsmCours;
use Xcsm\EnricherPlugin\Models\XcsmGranule;
use Xcsm\EnricherPlugin\Models\XcsmProgression;

/**
 * XcsmReaderController
 *
 * Sert les pages du lecteur offline aux etudiants.
 *
 * Architecture Offline-First :
 *  - Toutes les donnees sont lues depuis MySQL local (jamais depuis l'API).
 *  - Le Service Worker (sw.js) met en cache les pages Blade rendues.
 *  - Si l'etudiant est offline, le Service Worker sert le cache.
 *  - La progression est trackee via Alpine.js + localStorage + fetch.
 *
 * Routes :
 *  GET /xcsm/reader/cours/{xcsmCoursId}                    -> show()
 *  GET /xcsm/reader/cours/{xcsmCoursId}/granule/{granuleId} -> granule()
 */
class XcsmReaderController extends Controller
{
    // =========================================================================
    // GET /xcsm/reader/cours/{xcsmCoursId}
    // =========================================================================

    /**
     * Affiche la page principale du lecteur pour un cours.
     *
     * Charge :
     *  - Le cours et sa hierarchie complete (Partie > Chapitre > Section > SS)
     *  - Les IDs des granules consultes par l'etudiant (pour marquer visuellement)
     *  - Le premier granule de la table des matieres (pour l'affichage initial)
     *
     * Vue : xcsm::xcsm.reader
     *
     * @param  string $xcsmCoursId  UUID du cours XCSM (remote_id dans xcsm_cours)
     */
    public function show(Request $request, string $xcsmCoursId)
    {
        // Charge le cours avec toute la hierarchie en eager loading
        // pour eviter le probleme N+1 dans le template Blade.
        $cours = XcsmCours::where('remote_id', $xcsmCoursId)
            ->where('statut', 'synced')
            ->with([
                'parties.chapitres.sections.sousSections',
            ])
            ->firstOrFail();

        // Recuperation des granule_ids deja consultes par cet etudiant
        // pour pre-remplir l'etat Alpine.js (evite un appel API supplementaire).
        $granulesConsultes = XcsmProgression::where('user_id', Auth::id())
            ->whereHas('granule.sousSection.section.chapitre.partie', function ($q) use ($cours) {
                $q->where('cours_id', $cours->id);
            })
            ->pluck('granule_id')
            ->toArray();

        // Total des granules pour le calcul de pourcentage cote client
        $totalGranules = XcsmGranule::whereHas(
            'sousSection.section.chapitre.partie',
            fn ($q) => $q->where('cours_id', $cours->id)
        )->count();

        // Premier granule du cours (affiche par defaut a l'ouverture)
        $premierGranule = XcsmGranule::whereHas(
            'sousSection.section.chapitre.partie',
            fn ($q) => $q->where('cours_id', $cours->id)->orderBy('numero')
        )
        ->join('xcsm_sous_sections as ss', 'xcsm_granules.sous_section_id', '=', 'ss.id')
        ->join('xcsm_sections as sec', 'ss.section_id', '=', 'sec.id')
        ->join('xcsm_chapitres as ch', 'sec.chapitre_id', '=', 'ch.id')
        ->join('xcsm_parties as p', 'ch.partie_id', '=', 'p.id')
        ->orderBy('p.numero')
        ->orderBy('ch.numero')
        ->orderBy('sec.numero')
        ->orderBy('ss.numero')
        ->orderBy('xcsm_granules.ordre')
        ->select('xcsm_granules.*')
        ->first();

        return view('xcsm::xcsm.reader', [
            'cours'              => $cours,
            'granulesConsultes'  => $granulesConsultes,
            'totalGranules'      => $totalGranules,
            'nbConsultes'        => count($granulesConsultes),
            'premierGranule'     => $premierGranule,
            'progressionPercent' => $totalGranules > 0
                ? round((count($granulesConsultes) / $totalGranules) * 100, 1)
                : 0,
        ]);
    }

    // =========================================================================
    // GET /xcsm/reader/cours/{xcsmCoursId}/granule/{granuleId}
    // =========================================================================

    /**
     * Retourne le contenu HTML d'un granule specifique (chargement AJAX).
     *
     * Le composant Alpine.js du lecteur appelle cet endpoint pour charger
     * le contenu d'un granule quand l'etudiant clique dans la table des matieres,
     * sans recharger toute la page.
     *
     * Retourne uniquement le fragment HTML du granule (partial Blade).
     *
     * @param  string $xcsmCoursId  UUID du cours (pour verification d'appartenance)
     * @param  string $granuleId    ID local ou remote_id du granule
     */
    public function granule(Request $request, string $xcsmCoursId, string $granuleId)
    {
        // Verification que le granule appartient bien au cours demande
        $granule = XcsmGranule::where(function ($q) use ($granuleId) {
                $q->where('id', $granuleId)
                  ->orWhere('remote_id', $granuleId);
            })
            ->whereHas(
                'sousSection.section.chapitre.partie.cours',
                fn ($q) => $q->where('remote_id', $xcsmCoursId)->where('statut', 'synced')
            )
            ->firstOrFail();

        // Enregistrement automatique de la consultation
        if (Auth::check()) {
            XcsmProgression::updateOrCreate(
                ['user_id' => Auth::id(), 'granule_id' => $granule->id],
                [
                    'date_consultation' => now(),
                    'nb_consultations'  => \DB::raw('nb_consultations + 1'),
                ]
            );
        }

        // Si la requete AJAX demande le fragment Blade
        if ($request->wantsJson() || $request->header('X-XCSM-Partial')) {
            return response()->json([
                'id'            => $granule->id,
                'remote_id'     => $granule->remote_id,
                'titre'         => $granule->titre,
                'contenu_html'  => $granule->contenu_html,
                'type_contenu'  => $granule->type_contenu,
            ]);
        }

        // Vue partielle HTML pour le remplacement Alpine.js
        return view('xcsm::components.xcsm.granule-content', [
            'granule' => $granule,
        ]);
    }
}
