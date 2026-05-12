<?php

declare(strict_types=1);

namespace Xcsm\EnricherPlugin\Tests\Feature;

use Xcsm\EnricherPlugin\Tests\TestCase;
use Illuminate\Support\Facades\Queue;
use Xcsm\EnricherPlugin\Jobs\SyncCoursFromXcsmJob;
use Xcsm\EnricherPlugin\XcsmServiceProvider;

/**
 * WebhookRoutesTest
 *
 * Tests d'integration des routes webhook.
 * Verifie que les webhooks Django arrivent correctement et que
 * le Job de sync est bien dispatche.
 *
 * Lance : ./vendor/bin/phpunit tests/Feature/WebhookRoutesTest.php
 */
class WebhookRoutesTest extends TestCase
{
    private string $secret = 'test-webhook-secret-32-chars-ok!';

    protected function getPackageProviders($app): array
    {
        return [XcsmServiceProvider::class];
    }

    protected function getEnvironmentSetUp($app): void
    {
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', [
            'driver'   => 'sqlite',
            'database' => ':memory:',
            'prefix'   => '',
        ]);
        $app['config']->set('xcsm.api_url', 'http://test.local/api/v1');
        $app['config']->set('xcsm.api_token', 'test-token');
        $app['config']->set('xcsm.webhook_secret', $this->secret);
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate', ['--database' => 'testing']);
        Queue::fake(); // Interception des Jobs dispatches
    }

    // =========================================================================

    /** @test */
    public function webhook_publish_dispatches_sync_job(): void
    {
        $payload = json_encode([
            'cours_id'         => 'cours-uuid-publish-test',
            'moodle_course_id' => 42,
            'event_type'       => 'publish',
        ]);

        $header = $this->buildSignatureHeader($payload);

        $response = $this->postJson(
            '/xcsm/webhook/publish',
            json_decode($payload, true),
            ['X-XCSM-Signature' => $header]
        );

        $response->assertStatus(202);
        $response->assertJson(['status' => 'accepted']);

        Queue::assertPushed(SyncCoursFromXcsmJob::class, function ($job) {
            return true; // Le Job a bien ete dispatche
        });
    }

    /** @test */
    public function webhook_publish_rejects_invalid_signature(): void
    {
        $payload = ['cours_id' => 'cours-uuid-test'];

        $response = $this->postJson(
            '/xcsm/webhook/publish',
            $payload,
            ['X-XCSM-Signature' => 't=999999999,v1=invalide']
        );

        $response->assertStatus(401);
        Queue::assertNotPushed(SyncCoursFromXcsmJob::class);
    }

    /** @test */
    public function webhook_publish_rejects_missing_cours_id(): void
    {
        $payload = json_encode(['event_type' => 'publish']); // Pas de cours_id
        $header  = $this->buildSignatureHeader($payload);

        $response = $this->postJson(
            '/xcsm/webhook/publish',
            json_decode($payload, true),
            ['X-XCSM-Signature' => $header]
        );

        $response->assertStatus(422);
        Queue::assertNotPushed(SyncCoursFromXcsmJob::class);
    }

    /** @test */
    public function webhook_delete_removes_cours_synchronously(): void
    {
        // Creer un cours en base pour le supprimer
        \Xcsm\EnricherPlugin\Models\XcsmCours::create([
            'remote_id' => 'cours-to-delete',
            'titre'     => 'Cours a supprimer',
            'statut'    => 'synced',
        ]);

        $payload = json_encode(['cours_id' => 'cours-to-delete', 'event_type' => 'delete']);
        $header  = $this->buildSignatureHeader($payload);

        $response = $this->postJson(
            '/xcsm/webhook/delete',
            json_decode($payload, true),
            ['X-XCSM-Signature' => $header]
        );

        $response->assertStatus(200);
        $this->assertDatabaseMissing('xcsm_cours', ['remote_id' => 'cours-to-delete']);
    }

    // =========================================================================
    // Helper
    // =========================================================================

    /**
     * Construit un header de signature HMAC valide pour les tests.
     */
    private function buildSignatureHeader(string $rawPayload): string
    {
        $timestamp = (string) time();
        $toSign    = $timestamp . '.' . $rawPayload;
        $sig       = hash_hmac('sha256', $toSign, $this->secret);
        return "t={$timestamp},v1={$sig}";
    }
}
