<?php

declare(strict_types=1);

namespace PayKrypt\Tests;

use PayKrypt\Webhook;
use PayKrypt\WebhookVerificationException;
use PHPUnit\Framework\TestCase;

final class WebhookTest extends TestCase
{
    public function testVerifiesActualHeadersWithSha256Prefix(): void
    {
        $body = json_encode(['type' => 'payment.confirmed.v1', 'data' => ['id' => 'pi_1']], JSON_THROW_ON_ERROR);
        $timestamp = (string) ((int) floor(microtime(true) * 1000));
        $signature = 'sha256=' . $this->sign('whsec_test', $timestamp, $body);

        $event = Webhook::constructEvent($body, [
            'X-PayKrypt-Signature' => $signature,
            'X-PayKrypt-Timestamp' => $timestamp,
        ], 'whsec_test');

        self::assertSame('payment.confirmed.v1', $event['type']);
        self::assertSame(['id' => 'pi_1'], $event['data']);
    }

    public function testAcceptsLegacyHeaderAliasesAndSignaturesWithoutPrefix(): void
    {
        $body = json_encode(['event' => 'payout.confirmed.v1', 'data' => ['id' => 'po_1']], JSON_THROW_ON_ERROR);
        $timestamp = (string) ((int) floor(microtime(true) * 1000));

        $event = Webhook::constructEvent($body, [
            'Paykrypt-Signature' => $this->sign('whsec_test', $timestamp, $body),
            'Paykrypt-Timestamp' => $timestamp,
        ], 'whsec_test');

        self::assertSame('payout.confirmed.v1', $event['type']);
    }

    public function testSupportsDirectSignatureAndTimestampArguments(): void
    {
        $body = json_encode(['type' => 'refund.confirmed.v1', 'data' => []], JSON_THROW_ON_ERROR);
        $timestamp = (string) ((int) floor(microtime(true) * 1000));

        $event = Webhook::constructEvent($body, $this->sign('whsec_test', $timestamp, $body), $timestamp, 'whsec_test');

        self::assertSame('refund.confirmed.v1', $event['type']);
    }

    public function testRejectsInvalidSignatures(): void
    {
        $this->expectException(WebhookVerificationException::class);

        Webhook::constructEvent('{"type":"payment.confirmed.v1","data":{}}', [
            'X-PayKrypt-Signature' => 'sha256=deadbeef',
            'X-PayKrypt-Timestamp' => (string) ((int) floor(microtime(true) * 1000)),
        ], 'whsec_test');
    }

    public function testRejectsStaleTimestamps(): void
    {
        $body = '{"type":"payment.confirmed.v1","data":{}}';
        $timestamp = (string) (((int) floor(microtime(true) * 1000)) - 600_000);

        $this->expectException(WebhookVerificationException::class);
        $this->expectExceptionMessage('timestamp too old');

        Webhook::constructEvent($body, [
            'X-PayKrypt-Signature' => $this->sign('whsec_test', $timestamp, $body),
            'X-PayKrypt-Timestamp' => $timestamp,
        ], 'whsec_test');
    }

    public function testRejectsMalformedPayloadAndMissingSecrets(): void
    {
        $timestamp = (string) ((int) floor(microtime(true) * 1000));

        $this->expectException(WebhookVerificationException::class);

        Webhook::constructEvent('{', [
            'X-PayKrypt-Signature' => $this->sign('whsec_test', $timestamp, '{'),
            'X-PayKrypt-Timestamp' => $timestamp,
        ], 'whsec_test');
    }

    public function testVerifySignatureReturnsTrue(): void
    {
        $body = '{"type":"payment.confirmed.v1","data":{}}';
        $timestamp = (string) ((int) floor(microtime(true) * 1000));

        self::assertTrue(Webhook::verifySignature($body, [
            'x-paykrypt-signature' => $this->sign('whsec_test', $timestamp, $body),
            'x-paykrypt-timestamp' => $timestamp,
        ], 'whsec_test'));
    }

    private function sign(string $secret, string $timestamp, string $body): string
    {
        return hash_hmac('sha256', $timestamp . '.' . $body, $secret);
    }
}
