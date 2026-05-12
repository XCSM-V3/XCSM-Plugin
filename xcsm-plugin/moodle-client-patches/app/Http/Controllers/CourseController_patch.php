<?php

declare(strict_types=1);

namespace App\Http\Controllers;

/**
 * CourseController — Patch d'integration XCSM
 *
 * Ce fichier documente les modifications a apporter au CourseController
 * existant de Moodle-Client pour integrer le plugin XCSM.
 *
 * METHODE D'INTEGRATION :
 * Ne pas remplacer le fichier entier. Appliquer uniquement les methodes
 * et blocs marques /* XCSM PATCH * / dans le controleur existant.
 *
 * Les deux modifications principales :
 *  1. show() : passer le statut XCSM a la vue du cours
 *  2. xcsmSettings() : nouvelle methode pour activer/desactiver XCSM sur un cours
 */
class CourseController_patch extends Controller
{
    /**
     * XCSM PATCH — Modifier la methode show() existante.
     *
     * Ajouter ces variables a la vue retournee par show() :
     *
     *   return view('courses.show', [
     *       // ... variables existantes ...
     *
     *       // DEBUT XCSM PATCH
     *       'xcsmEnabled'     => $course->xcsm_enabled,
     *       'xcsmCoursId'     => $course->xcsm_cours_id,
     *       'xcsmStatut'      => $course->xcsmCours?->statut ?? 'not_synced',
     *       'xcsmReaderUrl'   => $course->getXcsmReaderUrl(),
     *       'xcsmStudioUrl'   => $course->getXcsmStudioUrl(),
     *       'xcsmOfflineReady'=> $course->hasXcsmContentReady(),
     *       // FIN XCSM PATCH
     *   ]);
     */

    /**
     * XCSM PATCH — Nouvelle methode a ajouter dans CourseController.
     *
     * Active ou desactive le plugin XCSM pour un cours.
     * Route a enregistrer dans routes/web.php :
     *   Route::post('courses/{course}/xcsm/settings', [CourseController::class, 'xcsmSettings'])
     *        ->name('courses.xcsm.settings')
     *        ->middleware('auth');
     *
     * @param  \Illuminate\Http\Request $request
     * @param  \App\Models\Course       $course
     * @return \Illuminate\Http\RedirectResponse
     */
    public function xcsmSettings(\Illuminate\Http\Request $request, \App\Models\Course $course)
    {
        $request->validate([
            'xcsm_enabled'  => 'required|boolean',
            'xcsm_cours_id' => 'nullable|uuid',
        ]);

        $course->update([
            'xcsm_enabled'  => $request->boolean('xcsm_enabled'),
            'xcsm_cours_id' => $request->input('xcsm_cours_id'),
        ]);

        return back()->with('success', 'Paramètres XCSM mis à jour.');
    }
}
