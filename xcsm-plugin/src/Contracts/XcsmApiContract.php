<?php

declare(strict_types=1);

namespace Xcsm\EnricherPlugin\Contracts;

use Illuminate\Support\Facades\Log;
use Xcsm\EnricherPlugin\Exceptions\XcsmApiContractException;

/**
 * XcsmApiContract
 *
 * Définit et valide le contrat de l'API Django XCSM attendu par le plugin.
 *
 * Problème résolu :
 *   Si l'équipe Django renomme un champ (ex: contenu_html → html_content),
 *   SyncManager stockait silencieusement des champs vides sans erreur visible.
 *   Ce contrat rend l'erreur explicite, loggée et bloquante avant toute insertion.
 *
 * Usage dans SyncManager :
 *   XcsmApiContract::validateCoursArbre($arbre, $xcsmCoursId);
 *
 * Versioning :
 *   CONTRACT_VERSION doit être incrémenté à chaque changement de schéma.
 *   La commande `php artisan xcsm:check-contract` compare cette version
 *   avec celle exposée par l'API Django.
 */
class XcsmApiContract
{
    /**
     * Version du contrat API.
     * Doit correspondre à la version supportée par le backend Django.
     * Incrémenter ici ET dans xcsm-backend-additions lors de tout changement de schéma.
     */
    public const CONTRACT_VERSION = '1.0';

    private const COURS_REQUIRED_FIELDS = ['id', 'titre', 'parties'];

    private const PARTIE_REQUIRED_FIELDS = ['id', 'titre', 'chapitres'];

    private const CHAPITRE_REQUIRED_FIELDS = ['id', 'titre', 'sections'];

    private const SECTION_REQUIRED_FIELDS = ['id', 'titre', 'sous_sections'];

    private const SOUS_SECTION_REQUIRED_FIELDS = ['id', 'titre', 'granules'];

    private const GRANULE_REQUIRED_FIELDS = ['id', 'titre', 'contenu_html', 'ordre'];

    /** Champs optionnels connus — leur absence dans une réponse future signale un renommage */
    private const GRANULE_KNOWN_OPTIONAL_FIELDS = [
        'type_contenu',
        'source_pdf_page',
        'mongo_contenu_id',
    ];

    // =========================================================================
    // Validation principale
    // =========================================================================

    /**
     * Valide la réponse complète de GET /api/v1/contenu/cours/{uuid}/
     *
     * @throws XcsmApiContractException Si un champ obligatoire est absent
     */
    public static function validateCoursArbre(array $data, string $coursId = ''): void
    {
        $context = "cours='{$coursId}'";

        self::assertRequiredFields($data, self::COURS_REQUIRED_FIELDS, "racine {$context}");

        if (!is_array($data['parties'])) {
            throw new XcsmApiContractException(
                "Contrat API XCSM violé : 'parties' doit être un tableau pour {$context}. " .
                "Type reçu : " . gettype($data['parties'])
            );
        }

        foreach ($data['parties'] as $pi => $partie) {
            self::validatePartie($partie, "{$context} > partie[{$pi}]");
        }

        Log::channel(config('xcsm.log_channel', 'xcsm'))->debug(
            "[ApiContract] Contrat v" . self::CONTRACT_VERSION . " validé pour {$context}",
            ['parties' => count($data['parties'])]
        );
    }

    /**
     * Valide le payload d'un webhook reçu de Django.
     *
     * @throws XcsmApiContractException
     */
    public static function validateWebhookPayload(array $payload, string $event): void
    {
        $required = match ($event) {
            'publish', 'update' => ['cours_id', 'timestamp'],
            'delete'            => ['cours_id'],
            default             => ['cours_id'],
        };

        self::assertRequiredFields($payload, $required, "webhook event='{$event}'");
    }

    /**
     * Retourne un rapport de compatibilité entre une réponse API et le contrat.
     * Utilisé par `php artisan xcsm:check-contract` pour le diagnostic.
     *
     * @return array{ valid: bool, missing: string[], unexpected: string[], version: string }
     */
    public static function analyzeCompatibility(array $data): array
    {
        $missing    = [];
        $unexpected = [];

        foreach (self::COURS_REQUIRED_FIELDS as $field) {
            if (!array_key_exists($field, $data)) {
                $missing[] = "cours.{$field}";
            }
        }

        $firstGranule = self::extractFirstGranule($data);
        if ($firstGranule !== null) {
            foreach (self::GRANULE_REQUIRED_FIELDS as $field) {
                if (!array_key_exists($field, $firstGranule)) {
                    $missing[] = "granule.{$field}";
                }
            }
            $knownFields = array_merge(self::GRANULE_REQUIRED_FIELDS, self::GRANULE_KNOWN_OPTIONAL_FIELDS);
            foreach (array_keys($firstGranule) as $field) {
                if (!in_array($field, $knownFields, true)) {
                    $unexpected[] = "granule.{$field}";
                }
            }
        }

        return [
            'valid'      => empty($missing),
            'missing'    => $missing,
            'unexpected' => $unexpected,
            'version'    => self::CONTRACT_VERSION,
        ];
    }

    // =========================================================================
    // Validation hiérarchique privée
    // =========================================================================

    private static function validatePartie(mixed $partie, string $context): void
    {
        if (!is_array($partie)) {
            throw new XcsmApiContractException("Contrat API XCSM violé : {$context} n'est pas un tableau.");
        }
        self::assertRequiredFields($partie, self::PARTIE_REQUIRED_FIELDS, $context);
        foreach ($partie['chapitres'] as $ci => $chapitre) {
            self::validateChapitre($chapitre, "{$context} > chapitre[{$ci}]");
        }
    }

    private static function validateChapitre(mixed $chapitre, string $context): void
    {
        if (!is_array($chapitre)) {
            throw new XcsmApiContractException("Contrat API XCSM violé : {$context} n'est pas un tableau.");
        }
        self::assertRequiredFields($chapitre, self::CHAPITRE_REQUIRED_FIELDS, $context);
        foreach ($chapitre['sections'] as $si => $section) {
            self::validateSection($section, "{$context} > section[{$si}]");
        }
    }

    private static function validateSection(mixed $section, string $context): void
    {
        if (!is_array($section)) {
            throw new XcsmApiContractException("Contrat API XCSM violé : {$context} n'est pas un tableau.");
        }
        self::assertRequiredFields($section, self::SECTION_REQUIRED_FIELDS, $context);
        foreach ($section['sous_sections'] as $ssi => $ss) {
            self::validateSousSection($ss, "{$context} > sous_section[{$ssi}]");
        }
    }

    private static function validateSousSection(mixed $ss, string $context): void
    {
        if (!is_array($ss)) {
            throw new XcsmApiContractException("Contrat API XCSM violé : {$context} n'est pas un tableau.");
        }
        self::assertRequiredFields($ss, self::SOUS_SECTION_REQUIRED_FIELDS, $context);
        foreach ($ss['granules'] as $gi => $granule) {
            self::validateGranule($granule, "{$context} > granule[{$gi}]");
        }
    }

    private static function validateGranule(mixed $granule, string $context): void
    {
        if (!is_array($granule)) {
            throw new XcsmApiContractException("Contrat API XCSM violé : {$context} n'est pas un tableau.");
        }
        self::assertRequiredFields($granule, self::GRANULE_REQUIRED_FIELDS, $context);
    }

    // =========================================================================
    // Utilitaires
    // =========================================================================

    /** @throws XcsmApiContractException */
    private static function assertRequiredFields(array $data, array $required, string $context): void
    {
        $missing = array_filter($required, fn($field) => !array_key_exists($field, $data));

        if (!empty($missing)) {
            $missingStr = implode(', ', $missing);
            throw new XcsmApiContractException(
                "Contrat API XCSM violé (v" . self::CONTRACT_VERSION . ") — " .
                "Champs manquants dans {$context} : [{$missingStr}]. " .
                "Vérifiez la compatibilité entre le plugin v" . self::CONTRACT_VERSION .
                " et la version de l'API Django XCSM."
            );
        }
    }

    private static function extractFirstGranule(array $data): ?array
    {
        $g = $data['parties'][0]['chapitres'][0]['sections'][0]['sous_sections'][0]['granules'][0] ?? null;
        return is_array($g) ? $g : null;
    }
}
