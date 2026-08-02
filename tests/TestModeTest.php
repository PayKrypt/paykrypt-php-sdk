<?php

declare(strict_types=1);

namespace PayKrypt\Tests;

use GuzzleHttp\Psr7\HttpFactory;
use GuzzleHttp\Psr7\Response;
use PayKrypt\PayKryptApiException;
use PayKrypt\PayKryptClient;
use PHPUnit\Framework\TestCase;

final class TestModeTest extends TestCase
{
    public function testIsTestModeReadsTheKeyPrefix(): void
    {
        self::assertTrue($this->client(new FakeHttpClient(), 'pk_test_1a2b3c4d_deadbeef')->isTestMode());
        self::assertFalse($this->client(new FakeHttpClient(), 'pk_1a2b3c4d_deadbeef')->isTestMode());
    }

    public function testIsTestModeDoesNotMatchTestAnywhereInTheSecret(): void
    {
        // Guards against a str_contains implementation. The prefix is the whole signal.
        self::assertFalse($this->client(new FakeHttpClient(), 'pk_1a2b3c4d_testtesttest')->isTestMode());
    }

    public function testSimulationMethodsMapToExpectedEndpoints(): void
    {
        $fake = new FakeHttpClient(...array_fill(0, 5, new Response(200, [], '{"simulated":true}')));
        $client = $this->client($fake);

        $client->test->pay('pi 1', ['scenario' => 'confirm', 'chainId' => 'tron', 'assetSymbol' => 'USDT']);
        $client->test->expire('pi 1');
        $client->test->completePayout('po 1', ['outcome' => 'confirmed']);
        $client->test->completeRefund('re 1', ['outcome' => 'rejected', 'reason' => 'no funds']);
        $client->webhooks->deliveries(['limit' => 5, 'paymentIntentId' => 'pi 1']);

        $paths = array_map(
            static fn ($request): string => $request->getMethod() . ' ' . $request->getUri()->getPath()
                . ($request->getUri()->getQuery() ? '?' . $request->getUri()->getQuery() : ''),
            $fake->requests,
        );

        self::assertSame([
            'POST /v1/test/payment-intents/pi%201/pay',
            'POST /v1/test/payment-intents/pi%201/expire',
            'POST /v1/test/payouts/po%201/complete',
            'POST /v1/test/refunds/re%201/complete',
            'GET /v1/webhooks/deliveries?limit=5&paymentIntentId=pi%201',
        ], $paths);
    }

    public function testSimulatedPaymentReturnsTheSettlementDetails(): void
    {
        // The response is the point here, not the request. Return shapes are the part of an
        // SDK that is easiest to get wrong and hardest to notice, because a wrong shape still
        // compiles and still round-trips.
        $fake = new FakeHttpClient(new Response(200, [], json_encode([
            'simulated' => true,
            'scenario' => 'confirm',
            'paymentIntentId' => 'pi_1',
            'txId' => 'sandbox-tx-1',
            'amount' => '10.500000',
            'assetSymbol' => 'USDT',
            'chainId' => 'tron',
            'address' => 'TSandbox0000000000000000000000000',
            'confirmation' => 1,
        ], JSON_THROW_ON_ERROR)));

        $result = $this->client($fake)->test->pay('pi_1', ['scenario' => 'confirm']);

        self::assertIsArray($result);
        self::assertTrue($result['simulated']);
        self::assertSame('confirm', $result['scenario']);
        self::assertSame('sandbox-tx-1', $result['txId']);
        self::assertSame('10.500000', $result['amount']);
        self::assertSame(1, $result['confirmation']);
    }

    public function testExpireReturnsTheSimulatedEnvelopeRatherThanAnIntent(): void
    {
        $fake = new FakeHttpClient(new Response(200, [], json_encode([
            'simulated' => true,
            'paymentIntentId' => 'pi_1',
            'message' => 'Intent expiry backdated.',
        ], JSON_THROW_ON_ERROR)));

        $result = $this->client($fake)->test->expire('pi_1');

        self::assertSame(['simulated', 'paymentIntentId', 'message'], array_keys($result));
        self::assertArrayNotHasKey('status', $result);
    }

    public function testCompleteWithdrawalReportsKindOutcomeAndTxId(): void
    {
        $fake = new FakeHttpClient(new Response(200, [], json_encode([
            'simulated' => true,
            'kind' => 'payout',
            'id' => 'po_1',
            'outcome' => 'confirmed',
            'txId' => 'sandbox-withdraw-1',
        ], JSON_THROW_ON_ERROR)));

        $result = $this->client($fake)->test->completePayout('po_1', ['outcome' => 'confirmed']);

        self::assertSame('payout', $result['kind']);
        self::assertSame('confirmed', $result['outcome']);
        self::assertSame('sandbox-withdraw-1', $result['txId']);
        // A withdrawal completion carries no status field.
        self::assertArrayNotHasKey('status', $result);
    }

    public function testSimulationSendsNoIdempotencyKey(): void
    {
        // Reusing a txId is how an event is replayed here. An auto-generated idempotency key
        // would make the replay a no-op and quietly break the redelivery test it exists for.
        $fake = new FakeHttpClient(new Response(200, [], '{"simulated":true}'));

        $this->client($fake)->test->pay('pi_1', ['scenario' => 'confirm', 'txId' => 'fixed']);

        self::assertFalse($fake->requests[0]->hasHeader('Idempotency-Key'));
    }

    public function testForbiddenMeansTheTargetIsALiveMerchant(): void
    {
        $fake = new FakeHttpClient(new Response(403, [], json_encode([
            'statusCode' => 403,
            'message' => 'Payment intent does not belong to a test-mode merchant',
        ], JSON_THROW_ON_ERROR)));

        $this->expectException(PayKryptApiException::class);
        $this->expectExceptionMessage('Payment intent does not belong to a test-mode merchant');

        $this->client($fake)->test->pay('pi_1', ['scenario' => 'confirm']);
    }

    public function testDeliveriesReturnTheAttemptLogWithoutTheSigningSecret(): void
    {
        $fake = new FakeHttpClient(new Response(200, [], json_encode([[
            'id' => 'd1',
            'eventType' => 'payment.confirmed.v1',
            'payload' => ['paymentIntentId' => 'pi_1'],
            'attemptNumber' => 2,
            'httpStatus' => 500,
            'errorMessage' => null,
            'succeededAt' => null,
            'nextRetryAt' => '2026-08-01T10:05:00.000Z',
            'createdAt' => '2026-08-01T10:00:00.000Z',
            'endpointId' => 'we_1',
            'endpointUrl' => 'https://merchant.example/hooks',
            'status' => 'retrying',
        ]], JSON_THROW_ON_ERROR)));

        $deliveries = $this->client($fake)->webhooks->deliveries();

        self::assertCount(1, $deliveries);
        self::assertSame(2, $deliveries[0]['attemptNumber']);
        self::assertSame(500, $deliveries[0]['httpStatus']);
        self::assertSame('retrying', $deliveries[0]['status']);
        self::assertSame('https://merchant.example/hooks', $deliveries[0]['endpointUrl']);
        // Not selected server side. Asserting its absence means a change that started
        // returning it would fail a test rather than ship quietly.
        self::assertArrayNotHasKey('secret', $deliveries[0]);
    }

    public function testDeliveriesOmitEmptyFiltersFromTheQueryString(): void
    {
        $fake = new FakeHttpClient(new Response(200, [], '[]'));

        $this->client($fake)->webhooks->deliveries();

        self::assertSame('', $fake->requests[0]->getUri()->getQuery());
    }

    private function client(FakeHttpClient $fake, string $apiKey = 'pk_test_1a2b3c4d_deadbeef'): PayKryptClient
    {
        $factory = new HttpFactory();

        return new PayKryptClient([
            'apiKey' => $apiKey,
            'baseUrl' => 'https://api.example.test',
            'client' => $fake,
            'requestFactory' => $factory,
            'streamFactory' => $factory,
            'retryDelayMs' => 0,
            'retries' => 0,
        ]);
    }
}
