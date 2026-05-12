<?php

declare(strict_types=1);

namespace Xcsm\EnricherPlugin\Services;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\Log;
use Xcsm\EnricherPlugin\Exceptions\XcsmApiException;
use Xcsm\EnricherPlugin\Exceptions\XcsmOfflineException;

/**
 * ApiClient
 *
 * Client HTTP Guzzle pour communiquer avec l'API REST Django XCSM.
 *
 * Fonctionnalites :
 *  - Authentification Bearer automatique sur chaque requete
 *  - Retry middleware avec backoff exponentiel (erreurs 5xx, 429, timeouts)
 *  - Exceptions typees : XcsmOfflineException, XcsmApiException
 *  - Methode healthCheck() pour le monitoring
 *
 * Configuration via config/xcsm.php :
 *  - api_url       : URL de base de l'API
 *  - api_token     : Token Bearer
 *  - api_timeout   : Timeout HTTP en secondes
 *  - api_retries   : Nombre maximum de retries
 */
class ApiClient
{
    private Client $client;

    public function __construct(
        private readonly string $baseUrl,
        private readonly string $token,
        private readonly int    $timeout = 30,
        private readonly int    $maxRetries = 3,
    ) {
        $stack = HandlerStack::create();
        $stack->push($this->buildRetryMiddleware());

        $this->client = new Client([
            'base_uri' => rtrim($this->baseUrl, '/') . '/',
            'timeout'  => $this->timeout,
            'handler'  => $stack,
            'headers'  => [
                'Authorization' => 'Bearer ' . $this->token,
                'Accept'        => 'application/json',
                'Content-Type'  => 'application/json',
                'User-Agent'    => 'XCSM-Plugin-Laravel/1.0',
            ],
        ]);
    }

    // =========================================================================
    // API publique
    // =========================================================================

    /**
     * Requete GET vers l'API XCSM.
     *
     * @param  string $endpoint  Chemin relatif (ex: 'contenu/cours/{uuid}/')
     * @param  array  $query     Parametres de query string
     * @return array             Reponse decodee en tableau associatif
     *
     * @throws XcsmOfflineException Si le serveur est injoignable
     * @throws XcsmApiException     Si la reponse HTTP est une erreur (4xx, 5xx)
     */
    public function get(string $endpoint, array $query = []): array
    {
        return $this->request('GET', $endpoint, ['query' => $query]);
    }

    /**
     * Requete POST vers l'API XCSM.
     *
     * @param  string $endpoint  Chemin relatif
     * @param  array  $data      Corps de la requete (sera encode en JSON)
     * @return array             Reponse decodee
     *
     * @throws XcsmOfflineException
     * @throws XcsmApiException
     */
    public function post(string $endpoint, array $data = []): array
    {
        return $this->request('POST', $endpoint, ['json' => $data]);
    }

    /**
     * Requete DELETE vers l'API XCSM.
     *
     * @param  string $endpoint  Chemin relatif
     * @return bool              True si success
     *
     * @throws XcsmOfflineException
     * @throws XcsmApiException
     */
    public function delete(string $endpoint): bool
    {
        $this->request('DELETE', $endpoint);
        return true;
    }

    /**
     * Verifie la connectivite avec l'API XCSM.
     *
     * Effectue un GET simple avec un timeout reduit.
     * Utilisee par le dashboard admin pour afficher le statut de l'API.
     *
     * @return bool True si l'API repond avec un code 2xx
     */
    public function healthCheck(): bool
    {
        try {
            $response = $this->client->get('', [
                'timeout' => 5,
                'http_errors' => false,
            ]);
            return $response->getStatusCode() < 500;
        } catch (\Throwable) {
            return false;
        }
    }

    // =========================================================================
    // Methodes privees
    // =========================================================================

    /**
     * Execute une requete HTTP et gere les exceptions.
     *
     * @param  string $method   Methode HTTP (GET, POST, etc.)
     * @param  string $endpoint Chemin relatif
     * @param  array  $options  Options Guzzle
     * @return array            Reponse decodee
     */
    private function request(string $method, string $endpoint, array $options = []): array
    {
        $url = ltrim($endpoint, '/');

        try {
            Log::channel(config('xcsm.log_channel', 'xcsm'))->debug(
                "[ApiClient] {$method} {$url}",
                ['timeout' => $this->timeout]
            );

            $response = $this->client->request($method, $url, $options);
            $body     = (string) $response->getBody();

            if ($body === '') {
                return [];
            }

            $decoded  = json_decode($body, true);

            if (json_last_error() !== JSON_ERROR_NONE) {
                Log::channel(config('xcsm.log_channel', 'xcsm'))->warning(
                    "[ApiClient] Reponse non-JSON de {$url}",
                    ['body' => substr($body, 0, 200)]
                );
                return ['raw_body' => $body];
            }

            return $decoded;

        } catch (ConnectException $e) {
            Log::channel(config('xcsm.log_channel', 'xcsm'))->error(
                "[ApiClient] Serveur XCSM injoignable : {$e->getMessage()}"
            );
            throw new XcsmOfflineException(
                "Serveur XCSM injoignable ({$this->baseUrl}) : {$e->getMessage()}",
                0,
                $e
            );

        } catch (RequestException $e) {
            $statusCode = $e->getResponse()?->getStatusCode() ?? 0;
            $responseBody = $e->getResponse() ? (string) $e->getResponse()->getBody() : '';

            Log::channel(config('xcsm.log_channel', 'xcsm'))->error(
                "[ApiClient] Erreur HTTP {$statusCode} sur {$method} {$url}",
                [
                    'status'  => $statusCode,
                    'body'    => substr($responseBody, 0, 500),
                    'message' => $e->getMessage(),
                ]
            );

            throw new XcsmApiException(
                "Erreur API XCSM (HTTP {$statusCode}) : {$e->getMessage()}",
                $statusCode,
                $e
            );
        }
    }

    /**
     * Construit le middleware de retry Guzzle.
     *
     * Politique de retry :
     *  - Retente sur les erreurs serveur (5xx)
     *  - Retente sur les rate limits (429) avec respect du header Retry-After
     *  - Retente sur les timeouts/connexion (ConnectException)
     *  - NE retente PAS sur les erreurs client (4xx sauf 429)
     *  - Backoff exponentiel : 1s, 2s, 4s, 8s, 16s...
     *  - Maximum : $this->maxRetries tentatives
     *
     * @return callable
     */
    private function buildRetryMiddleware(): callable
    {
        return Middleware::retry(
            // Decider : faut-il retenter ?
            function (int $retries, Request $request, ?Response $response = null, ?\Throwable $exception = null): bool {
                if ($retries >= $this->maxRetries) {
                    return false;
                }

                // Retry sur les erreurs de connexion (serveur injoignable)
                if ($exception instanceof ConnectException) {
                    Log::channel(config('xcsm.log_channel', 'xcsm'))->warning(
                        "[ApiClient] Retry {$retries}/{$this->maxRetries} — connexion echouee",
                        ['uri' => (string) $request->getUri()]
                    );
                    return true;
                }

                // Retry sur les erreurs serveur (5xx) et rate limits (429)
                if ($response) {
                    $status = $response->getStatusCode();
                    if ($status >= 500 || $status === 429) {
                        Log::channel(config('xcsm.log_channel', 'xcsm'))->warning(
                            "[ApiClient] Retry {$retries}/{$this->maxRetries} — HTTP {$status}",
                            ['uri' => (string) $request->getUri()]
                        );
                        return true;
                    }
                }

                return false;
            },
            // Delai : backoff exponentiel
            function (int $retries, ?Response $response = null): int {
                // Respecter Retry-After si present (429)
                if ($response && $response->hasHeader('Retry-After')) {
                    $retryAfter = (int) $response->getHeaderLine('Retry-After');
                    return max($retryAfter, 1) * 1000;
                }

                // Backoff exponentiel : 1s, 2s, 4s, 8s, 16s...
                return (int) (pow(2, $retries) * 1000);
            }
        );
    }
}
