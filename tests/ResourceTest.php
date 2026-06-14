<?php

declare(strict_types=1);

namespace PayKrypt\Tests;

use GuzzleHttp\Psr7\HttpFactory;
use GuzzleHttp\Psr7\Response;
use PayKrypt\PayKryptClient;
use PHPUnit\Framework\TestCase;

final class ResourceTest extends TestCase
{
    public function testResourceMethodsMapToExpectedEndpoints(): void
    {
        $fake = new FakeHttpClient(...array_fill(0, 34, new Response(200, [], '{"success":true,"data":[]}')));
        $client = $this->client($fake);

        $client->paymentIntents->retrieve('pi 1');
        $client->paymentIntents->cancel('pi 1');
        $client->paymentIntents->refunds('pi 1');
        $client->payouts->createWithVerification(['verifiedMfaToken' => 'mfa', 'amount' => '1']);
        $client->payouts->retrieve('po 1');
        $client->payouts->list(['page' => 1]);
        $client->payouts->stats();
        $client->refunds->createWithVerification(['paymentIntentId' => 'id', 'amount' => '1']);
        $client->refunds->retrieve('re 1');
        $client->refunds->list(['limit' => 5]);
        $client->refunds->stats();
        $client->webhooks->register(['url' => 'https://example.test', 'events' => ['payment.confirmed.v1']]);
        $client->webhooks->list();
        $client->webhooks->delete('wh 1');
        $client->addressBook->create(['label' => 'Treasury']);
        $client->addressBook->list(['search' => 'Treasury']);
        $client->addressBook->retrieve('ab 1');
        $client->addressBook->delete('ab 1');
        $client->addressBook->whitelist('ab 1', 'mfa');
        $client->addressBook->unwhitelist('ab 1', 'mfa');
        $client->conversions->convert(['fromAssetId' => 1, 'toAssetId' => 2, 'amount' => 10]);
        $client->conversions->preview(['fromAssetId' => 1, 'toAssetId' => 2, 'amount' => 10]);
        $client->conversions->list(['page' => 2]);
        $client->conversions->stats();
        $client->apiKeys->create(['name' => 'Production', 'verifiedMfaToken' => 'mfa']);
        $client->apiKeys->list();
        $client->apiKeys->revoke('key 1', 'mfa');
        $client->apiKeys->delete('key 1', 'mfa');
        $client->merchants->me();
        $client->merchants->balances();
        $client->merchants->assetBalances();
        $client->merchants->stats();
        $client->assets->list(['includeInactive' => true]);
        $client->assets->listByChain('tron');

        $paths = array_map(
            static fn ($request): string => $request->getMethod() . ' ' . $request->getUri()->getPath()
                . ($request->getUri()->getQuery() ? '?' . $request->getUri()->getQuery() : ''),
            $fake->requests,
        );

        self::assertSame([
            'GET /v1/payment-intents/pi%201',
            'DELETE /v1/payment-intents/pi%201',
            'GET /v1/payment-intents/pi%201/refunds',
            'POST /v1/payouts/verify-and-create',
            'GET /v1/payouts/po%201',
            'GET /v1/payouts?page=1',
            'GET /v1/payouts/stats',
            'POST /v1/refunds/verify-and-create',
            'GET /v1/refunds/re%201',
            'GET /v1/refunds?limit=5',
            'GET /v1/refunds/stats',
            'POST /v1/webhooks',
            'GET /v1/webhooks',
            'DELETE /v1/webhooks/wh%201',
            'POST /v1/address-book',
            'GET /v1/address-book?search=Treasury',
            'GET /v1/address-book/ab%201',
            'DELETE /v1/address-book/ab%201',
            'POST /v1/address-book/ab%201/whitelist',
            'POST /v1/address-book/ab%201/unwhitelist',
            'POST /v1/conversions',
            'POST /v1/conversions/preview',
            'GET /v1/conversions?page=2',
            'GET /v1/conversions/stats',
            'POST /v1/api-keys',
            'GET /v1/api-keys',
            'POST /v1/api-keys/key%201/revoke',
            'DELETE /v1/api-keys/key%201',
            'GET /v1/merchants/me',
            'GET /v1/merchants/me/balances',
            'GET /v1/merchants/me/asset-balances',
            'GET /v1/merchants/me/stats',
            'GET /assets?includeInactive=true',
            'GET /assets/chain/tron',
        ], $paths);
    }

    public function testEnvelopeResourcesUnwrapData(): void
    {
        $fake = new FakeHttpClient(
            new Response(200, [], '{"success":true,"data":[{"code":"USD"}],"count":1}'),
            new Response(200, [], '{"success":true,"data":{"currency":"USD","prices":[]}}'),
            new Response(200, [], '{"success":true,"data":{"result":"100.00"}}'),
            new Response(200, [], '{"success":true,"data":{"symbol":"BTC"}}'),
        );
        $client = $this->client($fake);

        self::assertSame([['code' => 'USD']], $client->currencies->list());
        self::assertSame(['currency' => 'USD', 'prices' => []], $client->pricing->rates(['symbols' => ['BTC', 'ETH']]));
        self::assertSame(['result' => '100.00'], $client->pricing->convert([
            'amount' => 1,
            'fromSymbol' => 'BTC',
            'toCurrency' => 'USD',
        ]));
        self::assertSame(['symbol' => 'BTC'], $client->pricing->change24h(['symbol' => 'BTC']));
        self::assertSame('symbols=BTC%2CETH', $fake->requests[1]->getUri()->getQuery());
    }

    private function client(FakeHttpClient $fake): PayKryptClient
    {
        $factory = new HttpFactory();

        return new PayKryptClient([
            'apiKey' => 'pk_test_123',
            'baseUrl' => 'https://api.example.test',
            'client' => $fake,
            'requestFactory' => $factory,
            'streamFactory' => $factory,
            'retryDelayMs' => 0,
            'retries' => 0,
        ]);
    }
}
