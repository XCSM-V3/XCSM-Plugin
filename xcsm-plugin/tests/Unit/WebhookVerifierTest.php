<?php

declare(strict_types=1);

namespace Xcsm\EnricherPlugin\Tests\Unit;

use Orchestra\Testbench\TestCase;
use Illuminate\Http\Request;
use Xcsm\EnricherPlugin\Services\WebhookVerifier;

/**
 * WebhookVerifierTest
 *
 * Tests unitaires de la verification de signature HMAC-SHA256.
 *
 * Lance : ./vendor/bin/phpunit tests/Unit/WebhookVerifierTest.php
 */
class WebhookVerifierTest extends TestCase
{
    private WebhookVerifier $verifier;
    private string $secret = 'super_secret_de_test_32_chars_minimum';

    protected function setUp(): void
    {
        parent::setUp();
        $this->verifier = new WebhookVerifier($this->secret);
    }

    // =========================================================================

    /** @test */
    public function it_accepts_a_valid_signature(): void
    {
        $payload   = json_encode(['cours_id' => 'uuid-test', 'event_type' => 'publish']);
        $timestamp = (string) time();
        $toSign    = $timestamp . '.' . $payload;
        $sig       = hash_hmac('sha256', $toSign, $this->secret);
        $header    = "t={$timestamp},v1={$sig}";

        $request = Request::create('/webhook', 'POST', [], [], [], [
            'CONTENT_TYPE'          => 'application/json',
            'HTTP_X_XCSM_SIGNATURE' => $header,
        ], $payload);

        $this->assertTrue($this->verifier->verify($request));
    }

    /** @test */
    public function it_rejects_a_tampered_payload(): void
    {
        $realPayload    = json_encode(['cours_id' => 'uuid-test']);
        $tamperedPayload = json_encode(['cours_id' => 'uuid-autre']);
        $timestamp = (string) time();
        $toSign    = $timestamp . '.' . $realPayload;
        $sig       = hash_hmac('sha256', $toSign, $this->secret);
        $header    = "t={$timestamp},v1={$sig}";

        $request = Request::create('/webhook', 'POST', [], [], [], [
            'CONTENT_TYPE'          => 'application/json',
            'HTTP_X_XCSM_SIGNATURE' => $header,
        ], $tamperedPayload); // Payload different de celui signe

        $this->assertFalse($this->verifier->verify($request));
    }

    /** @test */
    public function it_rejects_an_expired_timestamp(): void
    {
        $payload   = json_encode(['cours_id' => 'uuid-test']);
        $timestamp = (string) (time() - 600); // 10 minutes dans le passe
        $toSign    = $timestamp . '.' . $payload;
        $sig       = hash_hmac('sha256', $toSign, $this->secret);
        $header    = "t={$timestamp},v1={$sig}";

        $request = Request::create('/webhook', 'POST', [], [], [], [
            'CONTENT_TYPE'          => 'application/json',
            'HTTP_X_XCSM_SIGNATURE' => $header,
        ], $payload);

        $this->assertFalse($this->verifier->verify($request));
    }

    /** @test */
    public function it_rejects_a_missing_signature_header(): void
    {
        $request = Request::create('/webhook', 'POST', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
        ], '{"cours_id":"test"}');

        $this->assertFalse($this->verifier->verify($request));
    }

    /** @test */
    public function it_rejects_a_wrong_secret(): void
    {
        $payload   = json_encode(['cours_id' => 'uuid-test']);
        $timestamp = (string) time();
        $toSign    = $timestamp . '.' . $payload;
        $sig       = hash_hmac('sha256', $toSign, 'mauvais_secret');
        $header    = "t={$timestamp},v1={$sig}";

        $request = Request::create('/webhook', 'POST', [], [], [], [
            'CONTENT_TYPE'          => 'application/json',
            'HTTP_X_XCSM_SIGNATURE' => $header,
        ], $payload);

        $this->assertFalse($this->verifier->verify($request));
    }

    /** @test */
    public function it_rejects_a_malformed_header(): void
    {
        $request = Request::create('/webhook', 'POST', [], [], [], [
            'CONTENT_TYPE'          => 'application/json',
            'HTTP_X_XCSM_SIGNATURE' => 'format_invalide_sans_egal',
        ], '{}');

        $this->assertFalse($this->verifier->verify($request));
    }
}
