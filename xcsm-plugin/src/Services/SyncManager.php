<?php

declare(strict_types=1);

namespace Xcsm\EnricherPlugin\Services;

use HTMLPurifier;
use HTMLPurifier_Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Xcsm\EnricherPlugin\Contracts\XcsmApiContract;
use Xcsm\EnricherPlugin\Exceptions\XcsmApiContractException;
use Xcsm\EnricherPlugin\Exceptions\XcsmApiException;
use Xcsm\EnricherPlugin\Exceptions\XcsmOfflineException;
use Xcsm\EnricherPlugin\Models\XcsmCours;
use Xcsm\EnricherPlugin\Models\XcsmDocument;
use Xcsm\EnricherPlugin\Models\XcsmGranule;
use Xcsm\EnricherPlugin\Models\XcsmPartie;
use Xcsm\EnricherPlugin\Models\XcsmChapitre;
use Xcsm\EnricherPlugin\Models\XcsmSection;
use Xcsm\EnricherPlugin\Models\XcsmSousSection;

/**
 * SyncManager
 *
 * Orchestrateur central de la synchronisation XCSM → MySQL local.
 *
 * Responsabilites :
 *  - Appeler l'API XCSM pour recuperer l'arbre complet d'un cours
 *  - Purifier le contenu HTML (anti-XSS via HTMLPurifier)
 *  - Inserer la hierarchie dans les tables xcsm_* (strategie delete + re-insert)
 *  - Gerer les statuts de synchronisation (syncing, synced, error)
 *  - Fournir les methodes de lecture (getStatut, isOnline)
 *
 * Strategie de synchronisation :
 *  Transaction ACID atomique "tout ou rien" :
 *    1. Marquer le cours en statut 'syncing'
 *    2. Supprimer toute la hierarchie existante (CASCADE)
 *    3. Re-inserer l'arbre complet depuis l'API
 *    4. Marquer le cours en statut 'synced'
 *    5. Rollback automatique en cas d'erreur
 *
 * Exigences :
 *  - SLO-01 : > 98% des publications syncees en < 10 minutes
 *  - ENF-04 : 0 perte de donnee en cas de coupure reseau
 *  - ENF-07 : contenu_html TOUJOURS purifie avant insertion
 */
class SyncManager
{
    /**
     * Instance HTMLPurifier (lazy loading).
     * Instanciee une seule fois par requete, reutilisee pour tous les granules.
     */
    private ?HTMLPurifier $purifier = null;

    public function __construct(
        private readonly ApiClient $apiClient,
    ) {}

    // =========================================================================
    // API PUBLIQUE — Synchronisation
    // =========================================================================

    /**
     * Synchronise un cours complet depuis l'API XCSM vers MySQL local.
     *
     * @param  string   $xcsmCoursId    UUID du cours dans XCSM (Django)
     * @param  int|null $moodleCourseId ID du cours dans Moodle-Client
     *
     * @throws XcsmOfflineException Si le serveur XCSM est injoignable
     * @throws XcsmApiException     Si l'API retourne une erreur
     * @throws \Throwable           En cas d'erreur inattendue (rollback automatique)
     */
    public function syncCours(string $xcsmCoursId, ?int $moodleCourseId = null): void
    {
        $logChannel = config('xcsm.log_channel', 'xcsm');

        Log::channel($logChannel)->info("[SyncManager] Debut sync cours='{$xcsmCoursId}'");

        // Marquer le cours en cours de synchronisation
        $this->updateCoursStatus($xcsmCoursId, 'syncing');

        try {
            // Appel API : recuperer l'arbre complet du cours
            $arbre = $this->apiClient->get("contenu/cours/{$xcsmCoursId}/");

            Log::channel($logChannel)->info("[SyncManager] Arbre recu pour cours='{$xcsmCoursId}'", [
                'parties' => count($arbre['parties'] ?? []),
            ]);

            // Valider le contrat API avant toute insertion (détecte les champs renommés)
            XcsmApiContract::validateCoursArbre($arbre, $xcsmCoursId);

            // Transaction atomique : supprimer puis re-inserer
            DB::transaction(function () use ($arbre, $xcsmCoursId, $moodleCourseId) {
                // Supprimer les donnees existantes (CASCADE supprime toute la hierarchie)
                XcsmCours::where('remote_id', $xcsmCoursId)->delete();

                // Inserer le cours
                $coursLocal = XcsmCours::create([
                    'remote_id'        => $xcsmCoursId,
                    'moodle_course_id' => $moodleCourseId,
                    'titre'            => $arbre['titre'] ?? 'Sans titre',
                    'description'      => $arbre['description'] ?? null,
                    'matiere_code'     => $arbre['matiere_code'] ?? null,
                    'enseignant_uuid'  => $arbre['enseignant_id'] ?? null,
                    'est_publie'       => true,
                    'statut'           => 'syncing',
                    'last_synced_at'   => now(),
                ]);

                // Inserer la hierarchie complete
                $this->insertHierarchie($coursLocal, $arbre['parties'] ?? []);
            });

            // Marquer comme synced (hors transaction pour eviter les faux positifs)
            $this->updateCoursStatus($xcsmCoursId, 'synced');

            Log::channel($logChannel)->info("[SyncManager] Sync terminee avec succes pour cours='{$xcsmCoursId}'");

        } catch (XcsmApiContractException $e) {
            $this->markCoursError($xcsmCoursId, $e->getMessage());
            Log::channel($logChannel)->critical(
                "[SyncManager] Contrat API violé pour cours='{$xcsmCoursId}' — " .
                "Mise à jour de l'API Django détectée. Vérifiez avec : php artisan xcsm:check-contract",
                ['message' => $e->getMessage()]
            );
            throw $e;

        } catch (XcsmOfflineException | XcsmApiException $e) {
            $this->markCoursError($xcsmCoursId, $e->getMessage());
            throw $e;

        } catch (\Throwable $e) {
            $this->markCoursError($xcsmCoursId, $e->getMessage());
            Log::channel($logChannel)->error(
                "[SyncManager] Erreur inattendue lors de la sync cours='{$xcsmCoursId}'",
                ['exception' => $e->getMessage(), 'trace' => $e->getTraceAsString()]
            );
            throw $e;
        }
    }

    /**
     * Supprime un cours et toute sa hierarchie du cache local.
     *
     * @param string $xcsmCoursId UUID du cours XCSM
     */
    public function deleteCours(string $xcsmCoursId): void
    {
        $logChannel = config('xcsm.log_channel', 'xcsm');

        $deleted = XcsmCours::where('remote_id', $xcsmCoursId)->delete();

        Log::channel($logChannel)->info(
            "[SyncManager] Cours supprime du cache local : '{$xcsmCoursId}' ({$deleted} entrees)"
        );
    }

    /**
     * Marque un cours comme etant en erreur.
     * Appele par SyncCoursFromXcsmJob::failed() apres epuisement des retries.
     *
     * @param string $xcsmCoursId UUID du cours
     * @param string $reason      Message d'erreur
     */
    public function markCoursError(string $xcsmCoursId, string $reason): void
    {
        XcsmCours::where('remote_id', $xcsmCoursId)->update([
            'statut'       => 'error',
            'error_reason' => mb_substr($reason, 0, 1000),
        ]);
    }

    // =========================================================================
    // API PUBLIQUE — Lecture
    // =========================================================================

    /**
     * Retourne le statut de synchronisation d'un cours.
     *
     * @param  string $xcsmCoursId UUID du cours XCSM
     * @return array               { statut, last_synced_at, titre, total_granules }
     */
    public function getStatut(string $xcsmCoursId): array
    {
        $cours = XcsmCours::where('remote_id', $xcsmCoursId)->first();

        if (!$cours) {
            return [
                'statut'         => 'not_synced',
                'status'         => 'not_found',
                'last_synced_at' => null,
                'titre'          => null,
                'total_granules' => 0,
            ];
        }

        // Comptage des granules via la hierarchie
        $totalGranules = XcsmGranule::whereHas(
            'sousSection.section.chapitre.partie',
            fn ($q) => $q->where('cours_id', $cours->id)
        )->count();

        return [
            'statut'         => $cours->statut,
            'status'         => $cours->statut,
            'last_synced_at' => $cours->last_synced_at?->toISOString(),
            'titre'          => $cours->titre,
            'total_granules' => $totalGranules,
            'error_reason'   => $cours->error_reason,
        ];
    }

    /**
     * Alias de getStatut() pour la retrocompatibilite avec v1.
     *
     * @param  string $xcsmCoursId
     * @return array
     */
    public function getSyncStatus(string $xcsmCoursId): array
    {
        return $this->getStatut($xcsmCoursId);
    }

    /**
     * Verifie si l'API XCSM est joignable.
     *
     * @return bool
     */
    public function isOnline(): bool
    {
        return $this->apiClient->healthCheck();
    }

    // =========================================================================
    // Methodes privees — Insertion hierarchique
    // =========================================================================

    /**
     * Insere toute la hierarchie d'un cours dans les tables xcsm_*.
     *
     * @param XcsmCours $coursLocal Instance du cours local cree
     * @param array     $parties    Tableau des parties depuis l'API
     */
    private function insertHierarchie(XcsmCours $coursLocal, array $parties): void
    {
        foreach ($parties as $partieData) {
            $partie = XcsmPartie::create([
                'cours_id'  => $coursLocal->id,
                'remote_id' => (string) ($partieData['id'] ?? ''),
                'titre'     => $partieData['titre'] ?? 'Sans titre',
                'numero'    => $partieData['numero'] ?? 0,
            ]);

            foreach ($partieData['chapitres'] ?? [] as $chapitreData) {
                $chapitre = XcsmChapitre::create([
                    'partie_id' => $partie->id,
                    'remote_id' => (string) ($chapitreData['id'] ?? ''),
                    'titre'     => $chapitreData['titre'] ?? 'Sans titre',
                    'numero'    => $chapitreData['numero'] ?? 0,
                ]);

                foreach ($chapitreData['sections'] ?? [] as $sectionData) {
                    $section = XcsmSection::create([
                        'chapitre_id' => $chapitre->id,
                        'remote_id'   => (string) ($sectionData['id'] ?? ''),
                        'titre'       => $sectionData['titre'] ?? 'Sans titre',
                        'numero'      => $sectionData['numero'] ?? 0,
                    ]);

                    foreach ($sectionData['sous_sections'] ?? [] as $ssData) {
                        $sousSection = XcsmSousSection::create([
                            'section_id' => $section->id,
                            'remote_id'  => (string) ($ssData['id'] ?? ''),
                            'titre'      => $ssData['titre'] ?? 'Sans titre',
                            'numero'     => $ssData['numero'] ?? 0,
                        ]);

                        foreach ($ssData['granules'] ?? [] as $granuleData) {
                            $this->insertGranule($sousSection, $granuleData, $coursLocal->id);
                        }
                    }
                }
            }
        }
    }

    /**
     * Insere un granule avec purification HTML.
     *
     * Le contenu HTML est TOUJOURS passe par HTMLPurifier avant insertion.
     * Le texte brut est derive par strip_tags() pour l'index FULLTEXT.
     *
     * @param XcsmSousSection $sousSection Instance de la sous-section parente
     * @param array           $data        Donnees du granule depuis l'API
     * @param int             $coursId     ID local du cours (pour cours_id_cached)
     */
    private function insertGranule(XcsmSousSection $sousSection, array $data, int $coursId): void
    {
        $htmlBrut = $data['contenu_html'] ?? '<p></p>';

        // Purification HTML anti-XSS (ENF-07)
        $htmlPurifie = $this->purifyHtml($htmlBrut);

        // Extraction du texte brut pour l'index FULLTEXT
        $texteBrut = strip_tags($htmlPurifie);
        $texteBrut = html_entity_decode($texteBrut, ENT_QUOTES, 'UTF-8');
        $texteBrut = preg_replace('/\s+/', ' ', trim($texteBrut));

        XcsmGranule::create([
            'sous_section_id'  => $sousSection->id,
            'cours_id_cached'  => $coursId,
            'remote_id'        => (string) ($data['id'] ?? ''),
            'mongo_contenu_id' => $data['mongo_contenu_id'] ?? null,
            'titre'            => $data['titre'] ?? 'Sans titre',
            'contenu_html'     => $htmlPurifie,
            'contenu_texte_brut' => $texteBrut,
            'type_contenu'     => $data['type_contenu'] ?? 'texte',
            'source_pdf_page'  => $data['source_pdf_page'] ?? null,
            'ordre'            => $data['ordre'] ?? 0,
        ]);
    }

    /**
     * Purifie le contenu HTML via HTMLPurifier.
     *
     * Configuration stricte :
     *  - Encode en UTF-8
     *  - Autorise uniquement les balises de contenu pedagogique
     *  - Autorise les iFrames YouTube/Vimeo (pour les videos integrees)
     *  - Supprime les evenements JavaScript (onclick, onerror, etc.)
     *  - URI schemes autorises : http, https, mailto uniquement
     *
     * @param  string $html HTML brut a purifier
     * @return string       HTML purifie
     */
    private function purifyHtml(string $html): string
    {
        if (!config('xcsm.purify_html', true)) {
            return $html;
        }

        if ($this->purifier === null) {
            $config = HTMLPurifier_Config::createDefault();

            // Encodage
            $config->set('Core.Encoding', 'UTF-8');

            // Balises HTML autorisees
            $config->set('HTML.Allowed', implode(',', [
                'p', 'br', 'strong', 'em', 'b', 'i', 'u', 's',
                'h1', 'h2', 'h3', 'h4', 'h5', 'h6',
                'ul', 'ol', 'li',
                'table', 'thead', 'tbody', 'tfoot', 'tr', 'th', 'td',
                'a[href|title|target]',
                'img[src|alt|title|width|height]',
                'blockquote', 'pre', 'code',
                'span[style|class]',
                'div[class]',
                'sup', 'sub',
                'figure', 'figcaption',
                'iframe[src|width|height|frameborder|allowfullscreen]',
            ]));

            // Autoriser les iFrames securisees (YouTube, Vimeo)
            $config->set('HTML.SafeIframe', true);
            $config->set('URI.SafeIframeRegexp', '%^(https?:)?//(www\.)?(youtube\.com|youtu\.be|vimeo\.com|player\.vimeo\.com)%');

            // URI schemes autorises
            $config->set('URI.AllowedSchemes', [
                'http'   => true,
                'https'  => true,
                'mailto' => true,
            ]);

            // Cache desactive (pas de fichier temporaire)
            $config->set('Cache.DefinitionImpl', null);

            // Nettoyage des CSS (enlever les expressions dangereuses)
            $config->set('CSS.AllowedProperties', [
                'color', 'background-color', 'font-weight', 'font-style',
                'text-decoration', 'text-align', 'margin', 'padding',
                'border', 'width', 'height', 'max-width',
            ]);

            // Definition HTML5 (pour figure et figcaption) - A METTRE EN DERNIER car maybeGetRawHTMLDefinition() finalise la configuration !
            $config->set('HTML.DefinitionID', 'xcsm_html5_def_' . uniqid());
            $config->set('HTML.DefinitionRev', 1);
            if ($def = $config->maybeGetRawHTMLDefinition()) {
                $def->addElement('figure', 'Block', 'Flow', 'Common');
                $def->addElement('figcaption', 'Inline', 'Flow', 'Common');
                $def->addAttribute('iframe', 'allowfullscreen', 'Bool');
            }

            $this->purifier = new HTMLPurifier($config);
        }

        return $this->purifier->purify($html);
    }

    /**
     * Met a jour le statut d'un cours.
     *
     * @param string $xcsmCoursId UUID du cours
     * @param string $statut      Nouveau statut (syncing, synced, error)
     */
    private function updateCoursStatus(string $xcsmCoursId, string $statut): void
    {
        $data = ['statut' => $statut];

        if ($statut === 'synced') {
            $data['last_synced_at'] = now();
            $data['error_reason']   = null;
        }

        XcsmCours::where('remote_id', $xcsmCoursId)->update($data);
    }
}
