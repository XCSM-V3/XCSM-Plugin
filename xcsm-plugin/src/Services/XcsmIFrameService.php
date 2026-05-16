<?php

declare(strict_types=1);

namespace Xcsm\EnricherPlugin\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Firebase\JWT\JWT;
use Firebase\JWT\Key;
use Exception;

/**
 * XcsmIFrameService
 *
 * Service de gestion complète de l'iFrame XCSM pour l'interface Studio.
 *
 * Responsabilités :
 * 1. Générer URLs sécurisées pour l'iFrame (JWT + CSP)
 * 2. Valider tokens JWT postMessage
 * 3. Gérer postMessage protocol standardisé XCSM
 * 4. Monitorer performance iFrame (< 2s)
 * 5. Appliquer sécurité (CSP, CORS, X-Frame-Options)
 *
 * Exigences conformité :
 * - EF-01 : iFrame chargement isolé
 * - EF-02 : postMessage bidirectionnel XCSM
 * - ENF-01 : Chargement < 2 secondes
 * - ENF-04 : CSP strict
 * - ENF-05 : CORS restreint
 *
 * @package Xcsm\EnricherPlugin\Services
 * @author Équipe XCSM
 * @version 1.0.0
 */
class XcsmIFrameService
{
    /**
     * Clé de signature JWT pour l'iFrame
     */
    private const JWT_ALGORITHM = 'HS256';

    /**
     * Durée de validité du JWT (15 minutes)
     */
    private const JWT_EXPIRATION = 900;

    /**
     * Tolerance pour validation timestamp postMessage (30 secondes)
     */
    private const POSTMESSAGE_TOLERANCE = 30;

    /**
     * Version courante du protocole postMessage XCSM.
     * Incrémenter lors de tout changement de format de message.
     * Le plugin accepte cette version ET les versions antérieures (rétrocompat).
     */
    public const POSTMESSAGE_PROTOCOL_VERSION = '1.0';

    /**
     * Versions du protocole postMessage supportées (rétrocompatibilité).
     * Ajouter l'ancienne version ici avant de la retirer définitivement.
     */
    private const POSTMESSAGE_SUPPORTED_VERSIONS = ['1.0'];

    /**
     * Constructeur du service
     */
    public function __construct() {}

    // =========================================================================
    // 1. GÉNÉRATION D'URLs iFrame SÉCURISÉES
    // =========================================================================

    /**
     * Génère l'URL complète pour l'iFrame Studio avec token JWT et CSP
     *
     * @param int $moodleCourseId      ID du cours Moodle
     * @param string|null $xcsmCoursId ID du cours XCSM (null = création)
     * @param array $additionalParams  Paramètres additionnels
     *
     * @return array {
     *   'url': string,               // URL complet iFrame
     *   'token': string,             // JWT token
     *   'expires_at': int,           // Unix timestamp expiration
     *   'csp_header': string,        // CSP à appliquer
     * }
     *
     * @throws Exception
     */
    public function generateIFrameUrl(
        int $moodleCourseId,
        ?string $xcsmCoursId = null,
        array $additionalParams = []
    ): array {
        // Générer JWT court-terme (15 min)
        $token = $this->generateJWT([
            'moodle_course_id' => $moodleCourseId,
            'xcsm_course_id'   => $xcsmCoursId,
            'scope'            => 'iframe:studio',
        ]);

        $frontendUrl = config('xcsm.frontend_url');
        $expiresAt = now()->addMinutes(15)->timestamp;

        $studioPath = (string) config('xcsm.studio_path', '/studio');
        $path = '/' . ltrim($studioPath, '/');

        $queryParams = array_merge([
            'token'             => $token,
            'moodle_course_id'  => $moodleCourseId,
            'xcsm_course_id'    => $xcsmCoursId,
            'mode'              => $xcsmCoursId ? 'edit' : 'create',
            'moodle_origin'     => config('app.url'),
        ], $additionalParams);

        $iframeUrl = $frontendUrl . $path . '?' . http_build_query($queryParams);

        Log::channel('xcsm')->debug(
            "[IFrame] URL générée",
            [
                'moodle_course_id' => $moodleCourseId,
                'xcsm_course_id'   => $xcsmCoursId ?? 'new',
                'expires_at'       => $expiresAt,
            ]
        );

        return [
            'url'        => $iframeUrl,
            'token'      => $token,
            'expires_at' => $expiresAt,
            'csp_header' => $this->generateCSPHeader($frontendUrl),
        ];
    }

    /**
     * Génère l'URL pour le widget de recherche embed
     *
     * @param array $params Paramètres (course_id, token, etc.)
     *
     * @return string
     */
    public function generateSearchWidgetUrl(array $params = []): string
    {
        $frontendUrl = config('xcsm.frontend_url');
        $token = $this->generateJWT([
            'scope' => 'iframe:search',
        ]);

        return $frontendUrl . '/embed/recherche?' . http_build_query(
            array_merge($params, ['token' => $token])
        );
    }

    /**
     * Génère l'URL pour le catalogue embed
     *
     * @param array $params Paramètres
     *
     * @return string
     */
    public function generateCatalogueUrl(array $params = []): string
    {
        $frontendUrl = config('xcsm.frontend_url');
        $token = $this->generateJWT([
            'scope' => 'iframe:catalogue',
        ]);

        return $frontendUrl . '/embed/catalogue?' . http_build_query(
            array_merge($params, ['token' => $token])
        );
    }

    // =========================================================================
    // 2. JWT GENERATION & VALIDATION
    // =========================================================================

    /**
     * Génère un JWT court-terme pour l'iFrame
     *
     * @param array $claims Claims JWT additionnels
     *
     * @return string
     */
    private function generateJWT(array $claims = []): string
    {
        $now = now()->timestamp;
        $key = $this->resolveJwtKey();

        $payload = array_merge([
            'iss' => config('app.url'),
            'sub' => 'xcsm:iframe',
            'iat' => $now,
            'exp' => $now + self::JWT_EXPIRATION,
            'jti' => Str::uuid()->toString(),
        ], $claims);

        return JWT::encode($payload, $key, self::JWT_ALGORITHM);
    }

    /**
     * Valide et décode un JWT iFrame
     *
     * @param string $token Token JWT à valider
     *
     * @return object Payload décodé
     *
     * @throws Exception Si le token est invalide ou expiré
     */
    public function validateJWT(string $token): object
    {
        try {
            $key = $this->resolveJwtKey();
            return JWT::decode($token, new Key($key, self::JWT_ALGORITHM));
        } catch (Exception $e) {
            Log::channel('xcsm')->warning(
                "[IFrame] JWT validation failed: {$e->getMessage()}"
            );
            throw new Exception("Invalid JWT token: {$e->getMessage()}");
        }
    }

    /**
     * Résout la clé JWT en décodant le préfixe base64: si présent.
     * Laravel stocke APP_KEY sous la forme "base64:xxx" — firebase/php-jwt
     * exige une string brute pour HMAC.
     */
    private function resolveJwtKey(): string
    {
        $key = config('xcsm.jwt_secret') ?? config('app.key') ?? '';

        if (!is_string($key)) {
            $key = '';
        }

        if (str_starts_with($key, 'base64:')) {
            return base64_decode(substr($key, 7));
        }

        if (empty($key)) {
            throw new Exception('XCSM JWT secret non configuré. Définissez XCSM_JWT_SECRET ou APP_KEY dans votre .env.');
        }

        return $key;
    }

    // =========================================================================
    // 3. POSTMESSAGE PROTOCOL XCSM
    // =========================================================================

    /**
     * Valide un message postMessage XCSM standard
     *
     * Format attendu :
     * {
     *   "action": "XCSM_READY|XCSM_PUBLISH_SUCCESS|...",
     *   "courseId": "uuid",
     *   "timestamp": 1715734890000,
     *   "data": { optional payload }
     * }
     *
     * @param array $message Message postMessage reçu
     * @param string $senderOrigin Origine du sender (à vérifier)
     *
     * @return bool True si valide
     *
     * @throws Exception
     */
    public function validatePostMessage(array $message, string $senderOrigin): bool
    {
        // 1. Vérifier l'origine
        $allowedOrigins = config('xcsm.allowed_postmessage_origins', [
            config('xcsm.frontend_url'),
        ]);

        if (!in_array($senderOrigin, $allowedOrigins, true)) {
            Log::channel('xcsm')->warning(
                "[IFrame] postMessage from untrusted origin",
                ['origin' => $senderOrigin, 'allowed' => $allowedOrigins]
            );
            return false;
        }

        // 2. Vérifier les champs requis
        $requiredFields = ['action', 'timestamp'];
        foreach ($requiredFields as $field) {
            if (!isset($message[$field])) {
                Log::channel('xcsm')->warning(
                    "[IFrame] Missing required field in postMessage: {$field}"
                );
                return false;
            }
        }

        // 3b. Vérifier la version du protocole (si présente — rétrocompat si absente)
        if (isset($message['version'])) {
            if (!in_array($message['version'], self::POSTMESSAGE_SUPPORTED_VERSIONS, true)) {
                Log::channel('xcsm')->warning(
                    "[IFrame] Version protocole postMessage non supportée : {$message['version']}",
                    ['supported' => self::POSTMESSAGE_SUPPORTED_VERSIONS]
                );
                // Non bloquant : on accepte avec un warning pour ne pas casser l'existant
            }
        }

        // 3. Vérifier la fraîcheur du timestamp (tolerance: 30s)
        $messageTime = $message['timestamp'] / 1000; // Convertir ms en s
        $timeDiff = abs(time() - $messageTime);

        if ($timeDiff > self::POSTMESSAGE_TOLERANCE) {
            Log::channel('xcsm')->warning(
                "[IFrame] postMessage timestamp too old",
                ['time_diff' => $timeDiff, 'tolerance' => self::POSTMESSAGE_TOLERANCE]
            );
            return false;
        }

        // 4. Valider l'action (liste blanche)
        $allowedActions = [
            'XCSM_READY',
            'XCSM_PUBLISH_SUCCESS',
            'XCSM_SAVE_DRAFT',
            'XCSM_SYNC_START',
            'XCSM_SYNC_COMPLETE',
            'XCSM_ERROR',
        ];

        if (!in_array($message['action'], $allowedActions, true)) {
            Log::channel('xcsm')->warning(
                "[IFrame] Invalid action in postMessage: {$message['action']}"
            );
            return false;
        }

        return true;
    }

    /**
     * Construit un message postMessage XCSM standard pour l'iFrame
     *
     * @param string $action Action (XCSM_READY, XCSM_SYNC_START, etc.)
     * @param array $data Données optionnelles
     *
     * @return array Message standardisé
     */
    public function buildPostMessage(string $action, array $data = []): array
    {
        return [
            'action'    => $action,
            'version'   => self::POSTMESSAGE_PROTOCOL_VERSION,
            'timestamp' => now()->timestamp * 1000,
            'nonce'     => Str::random(16),
            'data'      => $data,
        ];
    }

    // =========================================================================
    // 4. SÉCURITÉ - CSP, CORS, HEADERS
    // =========================================================================

    /**
     * Génère l'en-tête Content-Security-Policy pour l'iFrame
     *
     * Conforme ENF-04: CSP strict
     *
     * @param string $frontendUrl URL du frontend XCSM
     *
     * @return string En-tête CSP complet
     */
    private function generateCSPHeader(string $frontendUrl): string
    {
        $backendUrl = (string) config('xcsm.backend_url', config('xcsm.api_url', ''));

        $cspDirectives = [
            "default-src 'self'",                              // Deny by default
            "script-src 'self' 'unsafe-inline' 'unsafe-eval' https://cdn.jsdelivr.net https://cdnjs.cloudflare.com",
            "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com https://cdnjs.cloudflare.com",
            "frame-src {$frontendUrl}",                       // iFrame seulement depuis XCSM
            "img-src 'self' data: https:",                    // Images CDN + data URLs
            "font-src 'self' data: https://fonts.gstatic.com https://cdnjs.cloudflare.com",
            "connect-src 'self' {$backendUrl}",               // API calls
            "base-uri 'self'",
            "form-action 'self'",
        ];

        if (str_starts_with($frontendUrl, 'https://')) {
            $cspDirectives[] = 'upgrade-insecure-requests';
            $cspDirectives[] = 'block-all-mixed-content';
        }

        return implode('; ', $cspDirectives);
    }

    /**
     * Retourne les en-têtes de sécurité à appliquer à la vue Studio
     *
     * @return array Associatif : nom_header => valeur
     */
    public function getSecurityHeaders(): array
    {
        return [
            'Content-Security-Policy'       => $this->generateCSPHeader(config('xcsm.frontend_url')),
            'X-Frame-Options'               => 'SAMEORIGIN',          // Empêcher clickjacking
            'X-Content-Type-Options'        => 'nosniff',             // MIME-sniffing
            'X-XSS-Protection'              => '1; mode=block',       // IE XSS filter
            'Referrer-Policy'               => 'no-referrer',        // Privacy
            'Strict-Transport-Security'     => 'max-age=31536000; includeSubDomains', // HTTPS
        ];
    }

    /**
     * Retourne les origines CORS autorisées
     *
     * Conforme ENF-05: CORS restreint
     *
     * @return array URLs autorisées
     */
    public function getAllowedCorsOrigins(): array
    {
        return config('xcsm.allowed_cors_origins', [
            config('xcsm.frontend_url'),
            'https://studio.xcsm.cm',
        ]);
    }

    // =========================================================================
    // 5. PERFORMANCE MONITORING
    // =========================================================================

    /**
     * Enregistre les métriques de performance iFrame
     *
     * Conforme ENF-01: iFrame load time < 2s
     *
     * @param string $moodleCourseId ID du cours
     * @param float $loadTime Temps de chargement en ms
     * @param array $metrics Métriques additionnelles
     *
     * @return void
     */
    public function recordPerformanceMetrics(
        string $moodleCourseId,
        float $loadTime,
        array $metrics = []
    ): void {
        $key = "perf:iframe:{$moodleCourseId}";

        $data = array_merge([
            'load_time_ms'   => $loadTime,
            'timestamp'      => now()->timestamp,
            'within_slo'     => $loadTime < 2000,
        ], $metrics);

        Cache::put(
                $key,
                [
                    'load_time_ms'   => $loadTime,
                    'timestamp'      => now()->timestamp,
                    'within_slo'     => $loadTime < 2000,
                ],
                3600
            );

        // Alerte si > 2s
        if ($loadTime > 2000) {
            Log::channel('xcsm')->warning(
                "[IFrame] Performance SLO exceeded",
                ['course' => $moodleCourseId, 'load_time_ms' => $loadTime]
            );
        }
    }

    /**
     * Récupère les statistiques de performance pour une période
     *
     * @param string $moodleCourseId ID du cours
     *
     * @return array Statistiques
     */
    public function getPerformanceStats(string $moodleCourseId): array
    {
        $key = "perf:iframe:{$moodleCourseId}";
        $data = Cache::get($key, []);

        return [
            'load_time_ms'  => $data['load_time_ms'] ?? null,
            'within_slo'    => $data['within_slo'] ?? null,
            'last_recorded' => $data['timestamp'] ?? null,
        ];
    }

    // =========================================================================
    // 6. VALIDATION OFFLINE-FIRST CACHE
    // =========================================================================

    /**
     * Valide et initialise le cache offline pour un cours
     *
     * @param string $xcsmCoursId ID du cours XCSM
     * @param array $courseData Données du cours à mettre en cache
     *
     * @return bool
     */
    public function initializeOfflineCache(string $xcsmCoursId, array $courseData): bool
    {
        try {
            $cacheKey = "offline:course:{$xcsmCoursId}";

            Cache::put(
                $cacheKey,
                [
                    'course'     => $courseData,
                    'synced_at'  => now()->timestamp,
                    'ttl'        => 86400,
                ],
                1440 * 60
            );

            return true;
        } catch (Exception $e) {
            Log::channel('xcsm')->error(
                "[Offline] Cache initialization failed: {$e->getMessage()}"
            );
            return false;
        }
    }

    /**
     * Récupère le cache offline d'un cours
     *
     * @param string $xcsmCoursId
     *
     * @return array|null
     */
    public function getOfflineCache(string $xcsmCoursId): ?array
    {
        return Cache::get("offline:course:{$xcsmCoursId}");
    }
}
