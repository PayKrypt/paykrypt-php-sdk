<?php

declare(strict_types=1);

namespace PayKrypt\Resource;

use PayKrypt\PayKryptClient;

final class MerchantsResource
{
    public function __construct(private readonly PayKryptClient $client)
    {
    }

    public function me(): mixed
    {
        return $this->client->request('GET', '/v1/merchants/me');
    }

    public function balances(): mixed
    {
        return $this->client->request('GET', '/v1/merchants/me/balances');
    }

    public function assetBalances(): mixed
    {
        return $this->client->request('GET', '/v1/merchants/me/asset-balances');
    }

    public function stats(): mixed
    {
        return $this->client->request('GET', '/v1/merchants/me/stats');
    }
}
