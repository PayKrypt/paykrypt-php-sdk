<?php

declare(strict_types=1);

namespace PayKrypt\Tests;

use GuzzleHttp\Psr7\HttpFactory;
use GuzzleHttp\Psr7\Response;
use PayKrypt\PayKryptApiException;
use PayKrypt\PayKryptClient;
use PayKrypt\PayKryptException;
use PHPUnit\Framework\TestCase;

final class ClientTest extends TestCase
{
    public function testBuildsAuthenticatedJsonRequestsWithTrimmedBaseUrlAndQueryParams(): void
    {
        $client = $this->client(new FakeHttpClient(new Response(200, [], json_encode([
            'data' => [],
            'total' => 0,
            'page' => 2,
            'limit' => 10,
            'totalPages' => 0,
        ], JSON_THROW_ON_ERROR))), 'https://api.example.test/');

        $client->paymentIntents->list(['page' => 2, 'limit' => 10]);

        $request = $this->fake($client)->requests[0];
        self::assertSame('https://api.example.test/v1/payment-intents?page=2&limit=10', (string) $request->getUri());
        self::assertSame('Bearer pk_test_123', $request->getHeaderLine('Authorization'));
        self::assertSame('application/json', $request->getHeaderLine('Accept'));
    }

    public function testSendsJsonBodiesAndGeneratesIdempotencyKeysForCreateCalls(): void
    {
        $client = $this->client(new FakeHttpClient(new Response(200, [], '{"id":"pi_1"}')));

        $client->paymentIntents->create(['amount' => '100.00', 'currency' => 'USD']);

        $request = $this->fake($client)->requests[0];
        self::assertSame('application/json', $request->getHeaderLine('Content-Type'));
        self::assertMatchesRegularExpression(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i',
            $request->getHeaderLine('Idempotency-Key'),
        );
        self::assertSame('{"amount":"100.00","currency":"USD"}', (string) $request->getBody());
    }

    public function testAllowsCallersToOverrideIdempotencyKey(): void
    {
        $client = $this->client(new FakeHttpClient(new Response(200, [], '{"id":"po_1"}')));

        $client->payouts->create([
            'amount' => '95',
            'currency' => 'USDT',
            'destinationAddress' => 'TXYZ',
            'chainId' => 'tron',
        ], ['idempotencyKey' => 'order-123']);

        self::assertSame('order-123', $this->fake($client)->requests[0]->getHeaderLine('Idempotency-Key'));
    }

    public function testRetriesRetryableResponsesAndPreservesSameIdempotencyKey(): void
    {
        $fake = new FakeHttpClient(
            new Response(500, [], 'temporary'),
            new Response(200, [], '{"id":"pi_1"}'),
        );
        $client = $this->client($fake, retries: 1, retryDelayMs: 0);

        $client->paymentIntents->create(['amount' => '100.00', 'currency' => 'USD']);

        self::assertCount(2, $fake->requests);
        self::assertSame(
            $fake->requests[0]->getHeaderLine('Idempotency-Key'),
            $fake->requests[1]->getHeaderLine('Idempotency-Key'),
        );
    }

    public function testDoesNotRetryNonIdempotentWriteCallsWithoutAnIdempotencyKey(): void
    {
        $fake = new FakeHttpClient(new Response(500, [], 'temporary'));
        $client = $this->client($fake, retries: 2, retryDelayMs: 0);

        $this->expectException(PayKryptApiException::class);

        try {
            $client->request('POST', '/v1/webhooks', ['url' => 'https://example.test']);
        } finally {
            self::assertCount(1, $fake->requests);
        }
    }

    public function testParsesDocumentedErrorObjects(): void
    {
        $client = $this->client(new FakeHttpClient(new Response(404, [], json_encode([
            'error' => [
                'type' => 'invalid_request_error',
                'code' => 'payment_intent_not_found',
                'message' => 'No such payment intent',
                'param' => 'id',
                'doc_url' => 'https://docs.paykrypt.io/errors/payment_intent_not_found',
            ],
        ], JSON_THROW_ON_ERROR))));

        try {
            $client->paymentIntents->retrieve('pi_missing');
            self::fail('Expected API exception');
        } catch (PayKryptApiException $exception) {
            self::assertSame(404, $exception->getStatusCode());
            self::assertSame('payment_intent_not_found', $exception->getErrorCode());
            self::assertSame('invalid_request_error', $exception->getType());
            self::assertSame('id', $exception->getParam());
            self::assertSame('https://docs.paykrypt.io/errors/payment_intent_not_found', $exception->getDocUrl());
            self::assertSame('No such payment intent', $exception->getMessage());
        }
    }

    public function testParsesNestValidationErrors(): void
    {
        $client = $this->client(new FakeHttpClient(new Response(400, [], json_encode([
            'statusCode' => 400,
            'message' => ['amount must be a positive decimal number'],
            'error' => 'Bad Request',
        ], JSON_THROW_ON_ERROR))));

        try {
            $client->paymentIntents->create(['amount' => 'x', 'currency' => 'USD']);
            self::fail('Expected API exception');
        } catch (PayKryptApiException $exception) {
            self::assertSame(400, $exception->getStatusCode());
            self::assertSame('Bad Request', $exception->getType());
            self::assertSame('amount must be a positive decimal number', $exception->getMessage());
        }
    }

    public function testPlainErrorBodiesFallbackToReasonPhrase(): void
    {
        $client = $this->client(new FakeHttpClient(new Response(502, [], 'plain failure')), retries: 0);

        $this->expectExceptionObject(new PayKryptApiException('Bad Gateway', 502));
        $client->paymentIntents->retrieve('pi_1');
    }

    public function testParsesEmptyAndTextResponses(): void
    {
        $client = $this->client(new FakeHttpClient(
            new Response(204),
            new Response(200, [], 'ok'),
        ));

        self::assertNull($client->webhooks->delete('wh_1'));
        self::assertSame('ok', $client->request('GET', '/plain'));
    }

    public function testWrapsTransportFailures(): void
    {
        $client = $this->client(new FakeHttpClient(new FakeClientException('connection failed')), retries: 0);

        $this->expectException(PayKryptException::class);
        $client->paymentIntents->retrieve('pi_1');
    }

    private function client(
        FakeHttpClient $fake,
        string $baseUrl = 'https://api.example.test',
        int $retries = 3,
        int $retryDelayMs = 250,
    ): PayKryptClient {
        $factory = new HttpFactory();

        return new PayKryptClient([
            'apiKey' => 'pk_test_123',
            'baseUrl' => $baseUrl,
            'client' => $fake,
            'requestFactory' => $factory,
            'streamFactory' => $factory,
            'retries' => $retries,
            'retryDelayMs' => $retryDelayMs,
        ]);
    }

    private function fake(PayKryptClient $client): FakeHttpClient
    {
        $reflection = new \ReflectionProperty($client, 'httpClient');
        $fake = $reflection->getValue($client);
        self::assertInstanceOf(FakeHttpClient::class, $fake);

        return $fake;
    }
}
