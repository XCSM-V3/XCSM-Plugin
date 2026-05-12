<?php

declare(strict_types=1);

namespace Xcsm\EnricherPlugin\Tests\Unit;

use Mockery;
use Xcsm\EnricherPlugin\Tests\TestCase;
use Xcsm\EnricherPlugin\Services\ApiClient;
use Xcsm\EnricherPlugin\Services\SyncManager;
use Xcsm\EnricherPlugin\XcsmServiceProvider;
use Xcsm\EnricherPlugin\Exceptions\XcsmOfflineException;

/**
 * SyncManagerTest
 *
 * Tests unitaires du SyncManager avec mock ApiClient.
 * La base de donnees est simulee avec SQLite in-memory.
 *
 * Lance : ./vendor/bin/phpunit tests/Unit/SyncManagerTest.php
 */
class SyncManagerTest extends TestCase
{
    protected function getPackageProviders($app): array
    {
        return [XcsmServiceProvider::class];
    }

    protected function getEnvironmentSetUp($app): void
    {
        // Base SQLite en memoire pour les tests
        $app['config']->set('database.default', 'testing');
        $app['config']->set('database.connections.testing', [
            'driver'                  => 'sqlite',
            'database'                => ':memory:',
            'prefix'                  => '',
            'foreign_key_constraints' => true,
        ]);
        $app['config']->set('xcsm.api_url', 'http://test-xcsm.local/api/v1');
        $app['config']->set('xcsm.api_token', 'test-token');
        $app['config']->set('xcsm.webhook_secret', 'test-secret-32-chars-minimum-ok!');
    }

    protected function setUp(): void
    {
        parent::setUp();
        // Chargement des migrations par defaut de Laravel (ex: users) pour les foreign keys
        $this->loadLaravelMigrations(['--database' => 'testing']);
        // Execution des migrations du plugin
        $this->artisan('migrate', ['--database' => 'testing']);
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    // =========================================================================

    /** @test */
    public function it_syncs_a_cours_and_persists_hierarchy(): void
    {
        $xcsmCoursId = 'cours-uuid-test-001';
        $arbre       = $this->buildTestTree($xcsmCoursId);

        // Mock de l'ApiClient qui retourne l'arbre de test
        $mockApiClient = Mockery::mock(ApiClient::class);
        $mockApiClient->shouldReceive('get')
            ->with("contenu/cours/{$xcsmCoursId}/")
            ->once()
            ->andReturn($arbre);

        $syncManager = new SyncManager($mockApiClient);
        $syncManager->syncCours($xcsmCoursId, 42);

        // Verification de la persistance en base
        $this->assertDatabaseHas('xcsm_cours', [
            'remote_id'        => $xcsmCoursId,
            'titre'            => 'Cours de Test',
            'statut'           => 'synced',
            'moodle_course_id' => 42,
        ]);

        $this->assertDatabaseHas('xcsm_parties', ['titre' => 'Partie Test 1']);
        $this->assertDatabaseHas('xcsm_chapitres', ['titre' => 'Chapitre Test 1.1']);
        $this->assertDatabaseHas('xcsm_sections', ['titre' => 'Section Test 1.1.1']);
        $this->assertDatabaseHas('xcsm_sous_sections', ['titre' => 'SousSection Test 1.1.1.1']);
        $this->assertDatabaseHas('xcsm_granules', ['titre' => 'Granule Test 1']);
    }

    /** @test */
    public function it_purifies_xss_content_before_insertion(): void
    {
        $xcsmCoursId = 'cours-xss-test';
        $arbre = $this->buildTestTree($xcsmCoursId, [
            // Contenu HTML malicieux simule
            'contenu_html' => '<p>Contenu valide</p><script>alert("XSS")</script><img src=x onerror=alert(1)>',
        ]);

        $mockApiClient = Mockery::mock(ApiClient::class);
        $mockApiClient->shouldReceive('get')->andReturn($arbre);

        $syncManager = new SyncManager($mockApiClient);
        $syncManager->syncCours($xcsmCoursId);

        // Verification que le script XSS est supprime
        $granule = \Xcsm\EnricherPlugin\Models\XcsmGranule::first();
        $this->assertNotNull($granule);
        $this->assertStringNotContainsString('<script>', $granule->contenu_html);
        $this->assertStringNotContainsString('onerror', $granule->contenu_html);
        $this->assertStringContainsString('Contenu valide', $granule->contenu_html);
    }

    /** @test */
    public function it_is_idempotent_on_double_sync(): void
    {
        $xcsmCoursId = 'cours-idempotent-test';
        $arbre       = $this->buildTestTree($xcsmCoursId);

        $mockApiClient = Mockery::mock(ApiClient::class);
        $mockApiClient->shouldReceive('get')->twice()->andReturn($arbre);

        $syncManager = new SyncManager($mockApiClient);

        // Premiere sync
        $syncManager->syncCours($xcsmCoursId);
        // Deuxieme sync : ne doit pas doubler les entrees
        $syncManager->syncCours($xcsmCoursId);

        $this->assertEquals(1, \Xcsm\EnricherPlugin\Models\XcsmCours::where('remote_id', $xcsmCoursId)->count());
        $this->assertEquals(1, \Xcsm\EnricherPlugin\Models\XcsmGranule::count());
    }

    /** @test */
    public function it_sets_error_status_when_api_throws(): void
    {
        $xcsmCoursId = 'cours-error-test';

        $mockApiClient = Mockery::mock(ApiClient::class);
        $mockApiClient->shouldReceive('get')
            ->andThrow(new XcsmOfflineException('Serveur injoignable'));

        $syncManager = new SyncManager($mockApiClient);

        $this->expectException(XcsmOfflineException::class);
        $syncManager->syncCours($xcsmCoursId);

        $this->assertDatabaseHas('xcsm_cours', [
            'remote_id' => $xcsmCoursId,
            'statut'    => 'error',
        ]);
    }

    /** @test */
    public function it_deletes_cours_and_cascade(): void
    {
        $xcsmCoursId = 'cours-delete-test';
        $arbre       = $this->buildTestTree($xcsmCoursId);

        $mockApiClient = Mockery::mock(ApiClient::class);
        $mockApiClient->shouldReceive('get')->once()->andReturn($arbre);

        $syncManager = new SyncManager($mockApiClient);
        $syncManager->syncCours($xcsmCoursId);

        // Verification de la presence avant suppression
        $this->assertDatabaseHas('xcsm_cours', ['remote_id' => $xcsmCoursId]);
        $this->assertDatabaseHas('xcsm_granules', ['titre' => 'Granule Test 1']);

        // Suppression
        $syncManager->deleteCours($xcsmCoursId);

        // Verification de la cascade
        $this->assertDatabaseMissing('xcsm_cours',   ['remote_id' => $xcsmCoursId]);
        $this->assertDatabaseMissing('xcsm_granules', ['titre' => 'Granule Test 1']);
    }

    /** @test */
    public function get_statut_returns_not_synced_for_unknown_cours(): void
    {
        $mockApiClient = Mockery::mock(ApiClient::class);
        $syncManager   = new SyncManager($mockApiClient);

        $statut = $syncManager->getStatut('uuid-inconnu');

        $this->assertEquals('not_synced', $statut['statut']);
        $this->assertNull($statut['last_synced_at']);
    }

    // =========================================================================
    // Helpers
    // =========================================================================

    /**
     * Construit un arbre JSON minimal valide pour les tests.
     *
     * @param  string $coursId    UUID du cours
     * @param  array  $granuleOverride  Surcharge des champs du granule
     * @return array
     */
    private function buildTestTree(string $coursId, array $granuleOverride = []): array
    {
        return [
            'id'          => $coursId,
            'titre'       => 'Cours de Test',
            'description' => 'Description de test',
            'parties'     => [
                [
                    'id'     => 'partie-uuid-1',
                    'titre'  => 'Partie Test 1',
                    'numero' => 1,
                    'chapitres' => [
                        [
                            'id'       => 'chapitre-uuid-1',
                            'titre'    => 'Chapitre Test 1.1',
                            'numero'   => 1,
                            'sections' => [
                                [
                                    'id'           => 'section-uuid-1',
                                    'titre'        => 'Section Test 1.1.1',
                                    'numero'       => 1,
                                    'sous_sections'=> [
                                        [
                                            'id'      => 'ss-uuid-1',
                                            'titre'   => 'SousSection Test 1.1.1.1',
                                            'numero'  => 1,
                                            'granules'=> [
                                                array_merge([
                                                    'id'               => 'granule-uuid-1',
                                                    'titre'            => 'Granule Test 1',
                                                    'contenu_html'     => '<p>Contenu de test propre.</p>',
                                                    'type_contenu'     => 'texte',
                                                    'mongo_contenu_id' => 'mongo-id-1',
                                                    'ordre'            => 0,
                                                ], $granuleOverride),
                                            ],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ];
    }
}
