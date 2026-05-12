<?php

declare(strict_types=1);

namespace Xcsm\EnricherPlugin\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Xcsm\EnricherPlugin\Services\WebhookVerifier;

/**
 * VerifyXcsmWebhookSignature
 *
 * Middleware de verification de signature HMAC pour les webhooks XCSM.
 * Peut etre utilise en alternative a la verification dans WebhookController,
 * ou en couche supplementaire sur le groupe de routes webhook.
 *
 * Enregistrement dans app/Http/Kernel.php :
 *   protected $routeMiddleware = [
 *       'xcsm.webhook' => \Xcsm\EnricherPlugin\Http\Middleware\VerifyXcsmWebhookSignature::class,
 *   ];
 *
 * Usage dans les routes :
 *   Route::post('webhook/publish', ...)->middleware('xcsm.webhook');
 *
 * Note : WebhookController effectue deja la verification. Ce middleware est
 * une couche de defense en profondeur optionnelle.
 */
class VerifyXcsmWebhookSignature
{
    public function __construct(
        private readonly WebhookVerifier $verifier,
    ) {}

    /**
     * Intercepte la requete et verifie la signature HMAC avant de la transmettre.
     *
     * @param Request $request
     * @param Closure $next
     * @return Response
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->verifier->verify($request)) {
            return response()->json([
                'error' => 'Signature webhook XCSM invalide ou expiree.',
            ], 401);
        }

        return $next($request);
    }
}
