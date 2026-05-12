<?php

declare(strict_types=1);

namespace Xcsm\EnricherPlugin\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * WebhookVerifier
 *
 * Verifie l'authenticite et la fraicheur des webhooks emis par XCSM (Django).
 *
 * Protocole de signature (cote Django — webhook_sender.py) :
 *
 *   1. Django construit la chaine de signature :
 *        signed_string = str(timestamp) + "." + json_body
 *
 *   2. Django calcule :
 *        signature = HMAC-SHA256(key=WEBHOOK_SECRET, msg=signed_string)
 *        header    = "t=" + timestamp + ",v1=" + hex(signature)
 *
 *   3. Django envoie le header :
 *        X-XCSM-Signature: t=1700000000,v1=abc123...
 *
 * Protocole de verification (cote Laravel — cette classe) :
 *
 *   1. Lire le header X-XCSM-Signature
 *   2. Extraire t (timestamp) et v1 (signature hex)
 *   3. Verifier que le timestamp n'est pas trop ancien (anti-replay)
 *   4. Recalculer la signature avec le meme secret
 *   5. Comparer en temps constant (hash_equals)
 *
 * SECURITE : Le secret doit etre au minimum 32 caracteres aleatoires.
 * Generer avec : openssl rand -hex 32
 *
 * Exigence ENF-05 : Authentification cryptographique des webhooks.
 */
class WebhookVerifier
{
    public function __construct(
        private readonly string $secret,
        private readonly int    $toleranceSeconds = 300,
    ) {
        if (empty($this->secret)) {
            Log::channel(config('xcsm.log_channel', 'xcsm'))->critical(
                '[WebhookVerifier] XCSM_WEBHOOK_SECRET non defini. Les webhooks ne seront pas verifies.'
            );
        }
    }

    /**
     * Verifie la signature et la fraicheur d'une requete webhook entrante.
     *
     * @param  Request $request  Requete HTTP Laravel entrante
     * @return bool              true si la signature est valide et recente
     */
    public function verify(Request $request): bool
    {
        // Si le secret n'est pas configure, bloquer
        if (empty($this->secret)) {
            Log::channel(config('xcsm.log_channel', 'xcsm'))->error(
                '[WebhookVerifier] Secret vide — webhook rejete'
            );
            return false;
        }

        // Recuperer le header de signature
        $signatureHeader = $request->header('X-XCSM-Signature', '');

        if (empty($signatureHeader)) {
            Log::channel(config('xcsm.log_channel', 'xcsm'))->warning(
                '[WebhookVerifier] Header X-XCSM-Signature manquant',
                ['ip' => $request->ip()]
            );
            return false;
        }

        // Extraction des composants du header : t=...,v1=...
        $parts     = $this->parseSignatureHeader($signatureHeader);
        $timestamp = $parts['t']  ?? null;
        $v1        = $parts['v1'] ?? null;

        if ($timestamp === null || $v1 === null) {
            Log::channel(config('xcsm.log_channel', 'xcsm'))->warning(
                '[WebhookVerifier] Format de signature invalide',
                [
                    'header' => substr($signatureHeader, 0, 50),
                    'ip'     => $request->ip(),
                ]
            );
            return false;
        }

        // Anti-replay : rejet des webhooks trop anciens
        if (! $this->isTimestampRecent((int) $timestamp)) {
            Log::channel(config('xcsm.log_channel', 'xcsm'))->warning(
                '[WebhookVerifier] Webhook trop ancien (replay potentiel)',
                [
                    'age_seconds' => abs(time() - (int) $timestamp),
                    'tolerance'   => $this->toleranceSeconds,
                    'timestamp'   => $timestamp,
                    'ip'          => $request->ip(),
                ]
            );
            return false;
        }

        // Recalcul de la signature attendue
        $rawBody  = $request->getContent();
        $toSign   = $timestamp . '.' . $rawBody;
        $expected = hash_hmac('sha256', $toSign, $this->secret);

        // Comparaison en temps constant pour eviter les attaques par timing
        $isValid = hash_equals($expected, $v1);

        if (!$isValid) {
            Log::channel(config('xcsm.log_channel', 'xcsm'))->error(
                '[WebhookVerifier] Signature invalide',
                [
                    'received' => substr($v1, 0, 16) . '...',
                    'expected' => substr($expected, 0, 16) . '...',
                    'ip'       => $request->ip(),
                ]
            );
        } else {
            Log::channel(config('xcsm.log_channel', 'xcsm'))->info(
                '[WebhookVerifier] Signature valide',
                [
                    'timestamp' => $timestamp,
                    'ip'        => $request->ip(),
                ]
            );
        }

        return $isValid;
    }

    /**
     * Genere une signature HMAC de test.
     *
     * Utilitaire pour les tests unitaires et d'integration.
     * NE PAS utiliser en production cote client.
     *
     * @param  string   $body      Corps JSON
     * @param  int|null $timestamp Timestamp Unix (time() si null)
     * @return string              Header formaté : "t={ts},v1={sig}"
     */
    public function generateSignature(string $body, ?int $timestamp = null): string
    {
        $ts    = $timestamp ?? time();
        $toSign = $ts . '.' . $body;
        $hmac   = hash_hmac('sha256', $toSign, $this->secret);

        return "t={$ts},v1={$hmac}";
    }

    // =========================================================================
    // Methodes privees
    // =========================================================================

    /**
     * Parse le header de signature.
     * Format : "t=1700000000,v1=abc123..."
     *
     * @param  string $header
     * @return array{t?: string, v1?: string}
     */
    private function parseSignatureHeader(string $header): array
    {
        $result = [];
        foreach (explode(',', $header) as $part) {
            [$key, $value] = array_pad(explode('=', $part, 2), 2, null);
            if ($key !== null && $value !== null) {
                $result[trim($key)] = trim($value);
            }
        }
        return $result;
    }

    /**
     * Verifie que le timestamp du webhook est dans la fenetre de tolerance.
     *
     * @param int $timestamp  Timestamp Unix en secondes
     * @return bool
     */
    private function isTimestampRecent(int $timestamp): bool
    {
        return abs(time() - $timestamp) <= $this->toleranceSeconds;
    }
}
