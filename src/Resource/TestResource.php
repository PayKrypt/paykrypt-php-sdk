<?php

declare(strict_types=1);

namespace PayKrypt\Resource;

use PayKrypt\PayKryptClient;

/**
 * Simulation controls for test mode.
 *
 * These endpoints take no API key. They sit alongside the hosted-checkout endpoints, where the
 * resource id is the credential, so the key the client was constructed with is not sent and
 * would not be read.
 *
 * The gate is the TARGET, not the caller: each one resolves the intent, payout or refund, loads
 * its merchant, and returns 403 unless that merchant is in test mode. So a 403 here means the
 * thing you named belongs to a live business, not that your key was wrong. Since the key you
 * created the intent with is what decided its mode, creating with a live key and then calling
 * these is the usual cause.
 *
 * All four are throttled at 10 requests per minute per calling IP address. PayKryptClient
 * retries a 429 with backoff and honours Retry-After.
 *
 * @see https://docs.paykrypt.io/api/test-mode
 */
final class TestResource
{
    public function __construct(private readonly PayKryptClient $client)
    {
    }

    /**
     * Simulates a customer paying a test-mode intent.
     *
     * Publishes a synthetic deposit through the real settlement pipeline, so the same status
     * transitions, ledger postings and webhooks follow as for a real payment.
     *
     * `chainId` and `assetSymbol` are needed only on the first call for an intent, to decide
     * which deposit address to assign. After that the intent already has one.
     *
     * @param array{
     *     scenario: string,
     *     amount?: string,
     *     txId?: string,
     *     chainId?: string,
     *     assetSymbol?: string
     * } $params Scenario is one of detect, confirm, underpay, overpay, reject.
     */
    public function pay(string $paymentIntentId, array $params): mixed
    {
        return $this->client->request(
            'POST',
            '/v1/test/payment-intents/' . rawurlencode($paymentIntentId) . '/pay',
            $params,
        );
    }

    /**
     * Expires a test-mode intent now, rather than waiting for the expiry sweep.
     */
    public function expire(string $paymentIntentId): mixed
    {
        return $this->client->request(
            'POST',
            '/v1/test/payment-intents/' . rawurlencode($paymentIntentId) . '/expire',
        );
    }

    /**
     * Drives a test-mode payout to a terminal state.
     *
     * A sandbox payout stays `pending` until this is called, exactly as a real one does while it
     * is in flight, so all three real outcomes are reachable deterministically.
     *
     * @param array{outcome: string, txId?: string, reason?: string} $params
     *        Outcome is one of confirmed, rejected, haulted.
     */
    public function completePayout(string $payoutId, array $params): mixed
    {
        return $this->client->request(
            'POST',
            '/v1/test/payouts/' . rawurlencode($payoutId) . '/complete',
            $params,
        );
    }

    /**
     * As completePayout, for a refund.
     *
     * @param array{outcome: string, txId?: string, reason?: string} $params
     */
    public function completeRefund(string $refundId, array $params): mixed
    {
        return $this->client->request(
            'POST',
            '/v1/test/refunds/' . rawurlencode($refundId) . '/complete',
            $params,
        );
    }
}
