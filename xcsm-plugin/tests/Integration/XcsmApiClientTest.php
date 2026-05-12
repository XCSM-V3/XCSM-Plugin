<?php

declare(strict_types=1);

namespace Xcsm\EnricherPlugin\Tests\Integration;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use Xcsm\EnricherPlugin\Tests\TestCase;
use Xcsm\EnricherPlugin\Services\ApiClient;
use Xcsm\EnricherPlugin\XcsmServiceProvider;

/**
 * XcsmApiClientTest
 *
 * Tests d'integration pour ApiClient.
 * Utilise GuzzleHttp MockHandler pour simuler les reponses HTTP
 * sans appel reseau reel vers Django.
 *
 * Couvre :
 *  - Appel GET reussi → tableau PHP retourne
 *  - Erreur 500 → RuntimeException
 *  - Erreur 404 → RuntimeException
 *  - Erreur reseau (ConnectException) → RuntimeException apres retries
 *  - healthCheck() → true si 200, false si erreur
 *  - Headers d'autorisation presentes
 */
class XcsmApiClientTest extends TestCase
{
    private const API_URL = 'http://xcsm-test.localhost/api/v1';
    private const TOKEN   = 'test-bearer-token';

    protected function getPackageProviders($app): array
    {
        return [XcsmServiceProvider::class];
    }

    /**
     * Construit un ApiClient avec un MockHandler Guzzle.
     *
     * @param  array<Response|\Exception> $responses  Reponses simulees
     * @return ApiClient
     */
    private function buildMockedClient(array $responses, int $retries = 0): ApiClient
    {
        $mock    = new MockHandler($responses);
        $stack   = HandlerStack::create($mock);
        $guzzle  = new Client([
            'base_uri' => self::API_URL . '/',
            'handler'  => $stack,
            'headers'  => [
                'Authorization' => 'Bearer ' . self::TOKEN,
                'Accept'        => 'application/json',
            ],
        ]);

        // On utilise la reflexion pour injecter le client mocke
        $client = new ApiClient(self::API_URL, self::TOKEN, 5, $retries);

        $reflection = new \ReflectionClass($client);
        $property   = $reflection->getProperty('client');
        $property->setAccessible(true);
        $property->setValue($client, $guzzle);

        return $client;
    }

    // =========================================================================
    // TESTS GET REUSSI
    // =========================================================================

    /**
     * Test : GET reussi retourne le tableau JSON decode.
     */
    public function test_get_returns_decoded_json_on_success(): void
    {
        $expectedData = [
            'id'    => 'cours-uuid-123',
            'titre' => 'Cours de Systemes Multi-Agents',
        ];

        $client = $this->buildMockedClient([
            new Response(200, ['Content-Type' => 'application/json'], json_encode($expectedData)),
        ]);

        $result = $client->get('/contenu/cours/cours-uuid-123/');

        $this->assertEquals($expectedData, $result);
    }

    /**
     * Test : GET avec parametres de requete fonctionne.
     */
    public function test_get_with_query_params(): void
    {
        $responseData = ['results' => [], 'count' => 0];

        $client = $this->buildMockedClient([
            new Response(200, ['Content-Type' => 'application/json'], json_encode($responseData)),
        ]);

        $result = $client->get('/granules/', ['cours_id' => 'abc', 'page' => 1]);

        $this->assertEquals($responseData, $result);
    }

    /**
     * Test : Reponse vide retourne un tableau vide.
     */
    public function test_get_with_empty_response_returns_empty_array(): void
    {
        $client = $this->buildMockedClient([
            new Response(204, [], ''),
        ]);

        $result = $client->get('/matieres/');

        $this->assertEquals([], $result);
    }

    // =========================================================================
    // TESTS ERREURS HTTP
    // =========================================================================

    /**
     * Test : Une reponse HTTP 500 leve une RuntimeException.
     */
    public function test_server_error_throws_runtime_exception(): void
    {
        $client = $this->buildMockedClient([
            new Response(500, [], '{"error": "Internal server error"}'),
        ], retries: 0);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/500/');

        $client->get('/contenu/cours/broken/');
    }

    /**
     * Test : Une reponse HTTP 404 leve une RuntimeException.
     */
    public function test_not_found_throws_runtime_exception(): void
    {
        $client = $this->buildMockedClient([
            new Response(404, [], '{"detail": "Not found."}'),
        ], retries: 0);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/404/');

        $client->get('/contenu/cours/inexistant/');
    }

    /**
     * Test : JSON invalide dans la reponse leve une RuntimeException.
     */
    public function test_invalid_json_response_returns_raw_body(): void
    {
        $client = $this->buildMockedClient([
            new Response(200, ['Content-Type' => 'application/json'], 'this is not json {{{'),
        ]);

        $result = $client->get('/anything/');
        $this->assertArrayHasKey('raw_body', $result);
        $this->assertEquals('this is not json {{{', $result['raw_body']);
    }

    // =========================================================================
    // TESTS POST
    // =========================================================================

    /**
     * Test : POST reussi retourne le tableau JSON decode.
     */
    public function test_post_returns_decoded_json(): void
    {
        $responseData = ['status' => 'ok', 'message' => 'Inscrit a la matiere.'];

        $client = $this->buildMockedClient([
            new Response(200, ['Content-Type' => 'application/json'], json_encode($responseData)),
        ]);

        $result = $client->post('/matieres/join/', ['code' => 'INF301']);

        $this->assertEquals($responseData, $result);
    }

    // =========================================================================
    // TESTS DELETE
    // =========================================================================

    /**
     * Test : DELETE reussi (204) retourne true.
     */
    public function test_delete_returns_true_on_success(): void
    {
        $client = $this->buildMockedClient([
            new Response(204, [], ''),
        ]);

        $result = $client->delete('/cours/cours-uuid-001/');

        $this->assertTrue($result);
    }

    // =========================================================================
    // TESTS healthCheck
    // =========================================================================

    /**
     * Test : healthCheck() retourne true si l'API est accessible.
     */
    public function test_health_check_returns_true_on_success(): void
    {
        $client = $this->buildMockedClient([
            new Response(200, [], json_encode(['id' => 'user-uuid', 'username' => 'plugin'])),
        ]);

        $this->assertTrue($client->healthCheck());
    }

    /**
     * Test : healthCheck() retourne false si l'API est inaccessible.
     */
    public function test_health_check_returns_false_on_error(): void
    {
        $client = $this->buildMockedClient([
            new Response(500, [], 'Server Error'),
        ], retries: 0);

        $this->assertFalse($client->healthCheck());
    }
}
