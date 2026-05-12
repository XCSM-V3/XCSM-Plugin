<?php

declare(strict_types=1);

namespace Xcsm\EnricherPlugin\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Xcsm\EnricherPlugin\Models\XcsmCours;
use Xcsm\EnricherPlugin\Models\XcsmGranule;

/**
 * XcsmSearchController
 *
 * Recherche FULLTEXT offline dans le contenu des granules.
 *
 * Technologie : MySQL FULLTEXT INDEX en mode BOOLEAN sur
 * les colonnes contenu_texte_brut et titre des granules.
 * Aucun appel reseau — entierement local.
 *
 * Performance target : < 100ms pour 50 000 granules (cf. ENF-02).
 *
 * Routes :
 *  GET /xcsm/recherche               -> search()    (retourne une vue Blade)
 *  GET /xcsm/api/recherche           -> apiSearch()  (retourne JSON pour AJAX)
 */
class XcsmSearchController extends Controller
{
    /**
     * Nombre maximum de resultats par requete.
     */
    private const MAX_RESULTS = 50;

    /**
     * Nombre minimum de caracteres pour lancer une recherche.
     */
    private const MIN_QUERY_LENGTH = 3;

    // =========================================================================
    // GET /xcsm/recherche
    // =========================================================================

    /**
     * Affiche la page de recherche FULLTEXT avec les resultats.
     *
     * Parametres de query :
     *  - q         : termes de recherche (obligatoire)
     *  - cours_id  : filtrer sur un cours specifique (optionnel, UUID XCSM)
     *  - page      : pagination (optionnel, defaut 1)
     *
     * @param  Request $request
     */
    public function search(Request $request)
    {
        $query    = $request->input('q', '');
        $coursId  = $request->input('cours_id');
        $resultats = collect();

        if (strlen(trim($query)) >= self::MIN_QUERY_LENGTH) {
            $resultats = $this->executeSearch($query, $coursId);
        }

        // Recuperation des cours disponibles pour le filtre
        $coursDisponibles = XcsmCours::where('statut', 'synced')
            ->select('remote_id', 'titre')
            ->orderBy('titre')
            ->get();

        return view('xcsm::xcsm.recherche', [
            'query'            => $query,
            'coursId'          => $coursId,
            'resultats'        => $resultats,
            'total'            => $resultats->count(),
            'coursDisponibles' => $coursDisponibles,
        ]);
    }

    // =========================================================================
    // GET /xcsm/api/recherche
    // =========================================================================

    /**
     * Endpoint JSON pour la recherche AJAX (barre de recherche inline).
     *
     * @return \Illuminate\Http\JsonResponse
     */
    public function apiSearch(Request $request)
    {
        $query   = $request->input('q', '');
        $coursId = $request->input('cours_id');

        if (strlen(trim($query)) < self::MIN_QUERY_LENGTH) {
            return response()->json(['resultats' => [], 'total' => 0]);
        }

        $resultats = $this->executeSearch($query, $coursId);

        return response()->json([
            'resultats' => $resultats->map(function ($g) {
                return [
                    'id'          => $g->id,
                    'remote_id'   => $g->remote_id,
                    'titre'       => $g->titre,
                    'extrait'     => $this->extractSurrounding($g->contenu_texte_brut, $g->titre),
                    'cours_titre' => $g->sousSection->section->chapitre->partie->cours->titre ?? '',
                    'score'       => $g->score ?? 0,
                ];
            }),
            'total' => $resultats->count(),
        ]);
    }

    // =========================================================================
    // Methodes privees
    // =========================================================================

    /**
     * Execute la recherche FULLTEXT MySQL en mode BOOLEAN.
     *
     * @param  string      $query    Termes de recherche
     * @param  string|null $coursId  UUID XCSM du cours (filtre optionnel)
     * @return \Illuminate\Support\Collection
     */
    private function executeSearch(string $query, ?string $coursId): \Illuminate\Support\Collection
    {
        $queryNettoyee = $this->sanitizeFulltextQuery($query);

        $builder = XcsmGranule::selectRaw(
                'xcsm_granules.*,
                 MATCH(contenu_texte_brut, titre) AGAINST(? IN BOOLEAN MODE) AS score',
                [$queryNettoyee]
            )
            ->whereRaw(
                'MATCH(contenu_texte_brut, titre) AGAINST(? IN BOOLEAN MODE)',
                [$queryNettoyee]
            )
            ->with([
                'sousSection.section.chapitre.partie.cours',
            ])
            ->orderByDesc('score')
            ->limit(self::MAX_RESULTS);

        if ($coursId) {
            $builder->whereHas(
                'sousSection.section.chapitre.partie.cours',
                fn ($q) => $q->where('remote_id', $coursId)
            );
        }

        return $builder->get();
    }

    /**
     * Nettoie et securise une query pour MySQL FULLTEXT.
     *
     * @param  string $query
     * @return string
     */
    private function sanitizeFulltextQuery(string $query): string
    {
        $clean = preg_replace('/[+\-><\(\)~*"@]+/', ' ', $query);
        $clean = trim($clean);

        $mots = array_filter(explode(' ', $clean));
        if (count($mots) === 1) {
            return trim($clean) . '*';
        }

        return $clean;
    }

    /**
     * Extrait 200 caracteres autour de la premiere occurrence du terme recherche.
     *
     * @param  string $text  Texte brut du granule
     * @param  string $titre Titre du granule (fallback)
     * @return string        Extrait avec "..." si tronque
     */
    private function extractSurrounding(string $text, string $titre): string
    {
        if (strlen($text) <= 200) {
            return $text;
        }

        return substr($text, 0, 200) . '...';
    }
}
