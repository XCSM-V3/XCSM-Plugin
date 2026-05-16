<?php

declare(strict_types=1);

namespace Xcsm\EnricherPlugin\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Xcsm\EnricherPlugin\Services\XcsmIFrameService;
use Symfony\Component\HttpFoundation\Response;

/**
 * ApplyIFrameSecurityHeaders Middleware
 *
 * Applique les en-têtes de sécurité stricts pour l'iFrame Studio XCSM.
 *
 * Fonctionnalités :
 * 1. Content-Security-Policy (CSP) strict
 * 2. X-Frame-Options pour empêcher le clickjacking
 * 3. CORS headers pour l'iFrame
 * 4. Autres en-têtes de sécurité (X-Content-Type-Options, etc.)
 *
 * Conforme :
 * - ENF-04 : CSP strict
 * - ENF-05 : CORS restreint
 * - ENF-06 : X-Frame-Options
 *
 * Utilisation dans le ServiceProvider :
 *
 *   Route::prefix('xcsm')
 *     ->middleware(['web', 'auth', ApplyIFrameSecurityHeaders::class])
 *     ->group(function () {
 *       Route::get('/studio/{id}', ...);
 *     });
 *
 * @package Xcsm\EnricherPlugin\Http\Middleware
 * @author Équipe XCSM
 * @version 1.0.0
 */
class ApplyIFrameSecurityHeaders
{
    /**
     * Constructeur avec injection de dépendance
     *
     * @param XcsmIFrameService $iframeService
     */
    public function __construct(
        private readonly XcsmIFrameService $iframeService
    ) {}

    /**
     * Traite la requête et applique les en-têtes de sécurité
     *
     * @param Request $request
     * @param Closure $next
     *
     * @return Response
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        // Appliquer les en-têtes de sécurité pour l'iFrame
        $headers = $this->iframeService->getSecurityHeaders();

        foreach ($headers as $name => $value) {
            $response->header($name, $value);
        }

        // Log pour tracking
        Log::channel('xcsm')->debug(
            '[IFrame Security] Headers applied',
            [
                'path'    => $request->path(),
                'method'  => $request->method(),
                'headers' => array_keys($headers),
            ]
        );

        return $response;
    }
}
