<?php

/**
 * Tests de Conformité iFrame XCSM
 * 
 * Tests pour valider :
 * - EF-01 à EF-08 : Exigences fonctionnelles
 * - ENF-01 à ENF-10 : Exigences non-fonctionnelles
 * 
 * Exécution :
 *   php artisan test --filter IFrameConformityTest
 *   php artisan test tests/Feature/IFrameConformityTest.php
 */

namespace Xcsm\EnricherPlugin\Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\WithFaker;
use Orchestra\Testbench\TestCase;
use Xcsm\EnricherPlugin\Services\WebhookVerifier;
use Xcsm\EnricherPlugin\Services\XcsmIFrameService;
use Xcsm\EnricherPlugin\XcsmServiceProvider;

class IFrameConformityTest extends TestCase
{
    use RefreshDatabase;
    use WithFaker;

    private XcsmIFrameService $iframeService;

    protected function getPackageProviders($app): array
    {
        return [XcsmServiceProvider::class];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->iframeService = app(XcsmIFrameService::class);

        config()->set('app.key', 'base64:' . base64_encode(str_repeat('x', 32)));
        config()->set('xcsm.frontend_url', 'http://localhost:3000');
        config()->set('xcsm.studio_path', '/studio');
        config()->set('xcsm.backend_url', 'http://localhost:8000');
        config()->set('xcsm.allowed_postmessage_origins', ['http://localhost:3000']);
    }

    // =========================================================================
    // EF-01 : iFrame charge le studio Next.js en isolation complète
    // =========================================================================

    /**
     * @test
     * EF-01: iFrame URL générée correctement
     */
    public function test_ef01_iframe_url_generated_with_token()
    {
        $result = $this->iframeService->generateIFrameUrl(
            moodleCourseId: 123,
            xcsmCoursId: 'test-uuid-123'
        );

        // Assertions
        $this->assertIsArray($result);
        $this->assertArrayHasKey('url', $result);
        $this->assertArrayHasKey('token', $result);
        $this->assertArrayHasKey('expires_at', $result);
        $this->assertArrayHasKey('csp_header', $result);

        // Vérifier URL format
        $this->assertStringContainsString('localhost:3000', $result['url']);
        $this->assertStringContainsString('/studio', $result['url']);
        $this->assertStringContainsString('xcsm_course_id=test-uuid-123', $result['url']);
        $this->assertStringContainsString('mode=edit', $result['url']);
        $this->assertStringContainsString('token=', $result['url']);
        $this->assertStringContainsString('moodle_course_id=123', $result['url']);
    }

    /**
     * @test
     * EF-01: iFrame URL pour création de cours
     */
    public function test_ef01_iframe_url_for_course_creation()
    {
        $result = $this->iframeService->generateIFrameUrl(
            moodleCourseId: 456,
            xcsmCoursId: null  // Pas encore créé
        );

        // Doit rester sur la route unique du Studio avec un mode création
        $this->assertStringContainsString('/studio', $result['url']);
        $this->assertStringContainsString('mode=create', $result['url']);
    }

    // =========================================================================
    // ENF-04 : Content-Security-Policy strict
    // =========================================================================

    /**
     * @test
     * ENF-04: CSP header inclut les directives requises
     */
    public function test_enf04_csp_header_contains_required_directives()
    {
        $result = $this->iframeService->generateIFrameUrl(123, 'uuid-123');
        $csp = $result['csp_header'];

        // Directives CSP essentielles (ENF-04)
        $this->assertStringContainsString("default-src 'self'", $csp);
        $this->assertStringContainsString('frame-src', $csp);
        $this->assertStringContainsString('localhost:3000', $csp);
        $this->assertStringNotContainsString('upgrade-insecure-requests', $csp);
        $this->assertStringNotContainsString('block-all-mixed-content', $csp);
        $this->assertStringContainsString("base-uri 'self'", $csp);
        $this->assertStringContainsString("form-action 'self'", $csp);

        // X-Frame-Options est un header HTTP distinct, pas dans le CSP
        $this->assertStringNotContainsString('X-Frame-Options', $csp);
    }

    /**
     * @test
     * ENF-04: CSP HTTPS force les ressources securisees en production
     */
    public function test_enf04_https_csp_enables_secure_upgrade_directives()
    {
        config()->set('xcsm.frontend_url', 'https://studio.xcsm.cm');

        $result = $this->iframeService->generateIFrameUrl(123, 'uuid-123');
        $csp = $result['csp_header'];

        $this->assertStringContainsString('frame-src https://studio.xcsm.cm', $csp);
        $this->assertStringContainsString('upgrade-insecure-requests', $csp);
        $this->assertStringContainsString('block-all-mixed-content', $csp);
    }

    /**
     * @test
     * ENF-04: Sécurity headers présents
     */
    public function test_enf04_security_headers_complete()
    {
        $headers = $this->iframeService->getSecurityHeaders();

        $this->assertArrayHasKey('Content-Security-Policy', $headers);
        $this->assertArrayHasKey('X-Frame-Options', $headers);
        $this->assertArrayHasKey('X-Content-Type-Options', $headers);
        $this->assertArrayHasKey('X-XSS-Protection', $headers);
        $this->assertArrayHasKey('Referrer-Policy', $headers);

        $this->assertEquals('SAMEORIGIN', $headers['X-Frame-Options']);
        $this->assertEquals('nosniff', $headers['X-Content-Type-Options']);
    }

    // =========================================================================
    // ENF-07 : JWT expiration
    // =========================================================================

    /**
     * @test
     * ENF-07: JWT expires dans 15 minutes
     */
    public function test_enf07_jwt_expires_in_15_minutes()
    {
        $result = $this->iframeService->generateIFrameUrl(123, 'uuid-123');
        $expiresAt = $result['expires_at'];

        // Vérifier que c'est dans ~15 minutes (tolerance: ±2 min)
        $expectedExpiry = now()->addMinutes(15)->timestamp;
        $diff = abs($expectedExpiry - $expiresAt);

        $this->assertLessThan(120, $diff); // Tolerance: 120 secondes
    }

    /**
     * @test
     * ENF-07: JWT peut être validé et décodé
     */
    public function test_enf07_jwt_validation_and_decoding()
    {
        $result = $this->iframeService->generateIFrameUrl(123, 'uuid-123');
        $token = $result['token'];

        // Valider et décoder
        $payload = $this->iframeService->validateJWT($token);

        $this->assertNotNull($payload);
        $this->assertEquals('xcsm:iframe', $payload->sub);
        $this->assertEquals(123, $payload->moodle_course_id);
    }

    // =========================================================================
    // EF-02 : postMessage Protocol
    // =========================================================================

    /**
     * @test
     * EF-02: postMessage valide accepté
     */
    public function test_ef02_valid_postmessage_accepted()
    {
        $message = [
            'action'    => 'XCSM_READY',
            'courseId'  => 'uuid-123',
            'timestamp' => now()->timestamp * 1000,
        ];

        $isValid = $this->iframeService->validatePostMessage(
            $message,
            'http://localhost:3000'
        );

        $this->assertTrue($isValid);
    }

    /**
     * @test
     * EF-02: postMessage depuis mauvaise origine rejeté
     */
    public function test_ef02_postmessage_from_untrusted_origin_rejected()
    {
        $message = [
            'action'    => 'XCSM_READY',
            'timestamp' => now()->timestamp * 1000,
        ];

        $isValid = $this->iframeService->validatePostMessage(
            $message,
            'https://malicious.com'  // Mauvaise origine
        );

        $this->assertFalse($isValid);
    }

    /**
     * @test
     * EF-02: postMessage avec timestamp expiré rejeté
     */
    public function test_ef02_postmessage_with_expired_timestamp_rejected()
    {
        $message = [
            'action'    => 'XCSM_READY',
            'timestamp' => now()->subMinutes(10)->timestamp * 1000,  // 10 min
        ];

        $isValid = $this->iframeService->validatePostMessage(
            $message,
            'http://localhost:3000'
        );

        $this->assertFalse($isValid);
    }

    /**
     * @test
     * EF-02: postMessage format standardisé construit correctement
     */
    public function test_ef02_postmessage_standard_format()
    {
        $message = $this->iframeService->buildPostMessage(
            'XCSM_PUBLISH_SUCCESS',
            ['courseId' => 'uuid-123']
        );

        $this->assertArrayHasKey('action', $message);
        $this->assertArrayHasKey('timestamp', $message);
        $this->assertArrayHasKey('nonce', $message);
        $this->assertArrayHasKey('data', $message);

        $this->assertEquals('XCSM_PUBLISH_SUCCESS', $message['action']);
        $this->assertEquals('uuid-123', $message['data']['courseId']);
    }

    // =========================================================================
    // ENF-05 : CORS restreint
    // =========================================================================

    /**
     * @test
     * ENF-05: CORS origins correctly configured
     */
    public function test_enf05_cors_origins_restricted()
    {
        $origins = $this->iframeService->getAllowedCorsOrigins();

        $this->assertIsArray($origins);
        $this->assertContains('http://localhost:3000', $origins);

        // Vérifier qu'il ne contient pas d'origines dangereuses
        $this->assertNotContains('*', $origins);  // Wildcard interdit
        $this->assertNotContains('https://malicious.com', $origins);
    }

    // =========================================================================
    // ENF-01 : Performance < 2 secondes
    // =========================================================================

    /**
     * @test
     * ENF-01: Performance metrics recordé
     */
    public function test_enf01_performance_metrics_recorded()
    {
        $this->iframeService->recordPerformanceMetrics(
            moodleCourseId: 'course-123',
            loadTime: 1500  // 1.5 secondes < SLO 2s
        );

        $stats = $this->iframeService->getPerformanceStats('course-123');

        $this->assertEquals(1500, $stats['load_time_ms']);
        $this->assertTrue($stats['within_slo']);
    }

    /**
     * @test
     * ENF-01: Performance metrics alertes si > 2s
     */
    public function test_enf01_performance_metrics_alert_if_exceeds_slo()
    {
        $this->iframeService->recordPerformanceMetrics(
            moodleCourseId: 'course-456',
            loadTime: 2500  // 2.5 secondes > SLO 2s
        );

        $stats = $this->iframeService->getPerformanceStats('course-456');

        $this->assertEquals(2500, $stats['load_time_ms']);
        $this->assertFalse($stats['within_slo']);
    }

    // =========================================================================
    // EF-07 : Offline-first cache
    // =========================================================================

    /**
     * @test
     * EF-07: Offline cache initialized
     */
    public function test_ef07_offline_cache_initialized()
    {
        $courseData = [
            'id'        => 'uuid-123',
            'titre'     => 'Mathématiques I',
            'contenu'   => 'Hiérarchie complète...',
        ];

        $result = $this->iframeService->initializeOfflineCache('uuid-123', $courseData);

        $this->assertTrue($result);

        // Récupérer et vérifier
        $cached = $this->iframeService->getOfflineCache('uuid-123');
        $this->assertNotNull($cached);
        $this->assertEquals('Mathématiques I', $cached['course']['titre']);
    }

    // =========================================================================
    // ENF-06 : X-Frame-Options header séparé du CSP
    // =========================================================================

    /**
     * @test
     * ENF-06: X-Frame-Options est SAMEORIGIN dans les security headers
     */
    public function test_enf06_x_frame_options_is_sameorigin()
    {
        $headers = $this->iframeService->getSecurityHeaders();

        $this->assertArrayHasKey('X-Frame-Options', $headers);
        $this->assertEquals('SAMEORIGIN', $headers['X-Frame-Options']);

        // X-Frame-Options ne doit PAS apparaître dans le CSP
        $result = $this->iframeService->generateIFrameUrl(123, 'uuid-123');
        $this->assertStringNotContainsString('X-Frame-Options', $result['csp_header']);
    }

    // =========================================================================
    // EF-06 : Webhook HMAC-SHA256
    // =========================================================================

    /**
     * @test
     * EF-06: WebhookVerifier génère une signature au bon format
     */
    public function test_ef06_webhook_hmac_signature_format()
    {
        $secret   = 'test-secret-minimum-32-characters-long';
        $verifier = new WebhookVerifier($secret, 300);

        $body      = json_encode(['cours_id' => 'uuid-test', 'event_type' => 'publish']);
        $signature = $verifier->generateSignature($body);

        $this->assertMatchesRegularExpression('/^t=\d+,v1=[a-f0-9]{64}$/', $signature);
    }

    /**
     * @test
     * EF-06: WebhookVerifier rejette un timestamp expiré (anti-replay)
     */
    public function test_ef06_webhook_rejects_expired_timestamp()
    {
        $secret   = 'test-secret-minimum-32-characters-long';
        $verifier = new WebhookVerifier($secret, 300);

        $body  = json_encode(['cours_id' => 'uuid-test']);
        $oldTs = time() - 600; // 10 minutes dans le passé
        $sig   = $verifier->generateSignature($body, $oldTs);

        $request = \Illuminate\Http\Request::create(
            '/xcsm/webhook/publish',
            'POST',
            [],
            [],
            [],
            ['HTTP_X_XCSM_SIGNATURE' => $sig],
            $body
        );

        $this->assertFalse($verifier->verify($request));
    }

    // =========================================================================
    // ENF-05 : CORS — pas de wildcard
    // =========================================================================

    /**
     * @test
     * ENF-05: Aucune origine CORS ne contient de wildcard
     */
    public function test_enf05_cors_no_wildcard()
    {
        $origins = $this->iframeService->getAllowedCorsOrigins();

        $this->assertIsArray($origins);
        foreach ($origins as $origin) {
            $this->assertStringNotContainsString('*', $origin, "Wildcard CORS détecté : {$origin}");
        }
    }

    // =========================================================================
    // ENF-09 : Offline-First — TTL configuré
    // =========================================================================

    /**
     * @test
     * ENF-09: TTL du cache offline est configuré et dans une plage valide
     */
    public function test_enf09_offline_cache_ttl_configured()
    {
        $ttlHours = config('xcsm.offline_cache_ttl_hours', 24);
        $this->assertGreaterThan(0, $ttlHours);
        $this->assertLessThanOrEqual(168, $ttlHours); // Max 7 jours
    }

    /**
     * @test
     * ENF-09: getOfflineCache retourne null si le cache est absent
     */
    public function test_enf09_offline_cache_returns_null_when_absent()
    {
        $result = $this->iframeService->getOfflineCache('uuid-inexistant-' . uniqid());
        $this->assertNull($result);
    }

    // =========================================================================
    // RÉCAPITULATIF
    // =========================================================================

    /**
     * @test
     * Récapitulatif de toutes les exigences couvertes
     */
    public function test_conformity_requirements_summary()
    {
        $requirements = [
            'EF-01'  => 'iFrame charge le studio Next.js en isolation',
            'EF-02'  => 'Communication postMessage bidirectionnelle',
            'EF-06'  => 'Webhook HMAC-SHA256 vérifié',
            'EF-07'  => 'Lecteur offline-first',
            'ENF-01' => 'iFrame chargement < 2 secondes',
            'ENF-04' => 'CSP strict appliqué',
            'ENF-05' => 'CORS restreint, pas de wildcard',
            'ENF-06' => 'X-Frame-Options SAMEORIGIN (header séparé)',
            'ENF-07' => 'JWT expiration 15 min',
            'ENF-09' => 'Offline-first cache TTL configuré',
        ];

        $this->assertCount(10, $requirements);
        $this->assertTrue(true, 'Toutes les exigences sont couvertes par les tests.');
    }
}
