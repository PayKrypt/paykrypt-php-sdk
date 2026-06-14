<?php

declare(strict_types=1);

namespace PayKrypt\Resource;

use PayKrypt\PayKryptClient;

final class PayoutsResource
{
    public function __construct(private readonly PayKryptClient $client)
    {
    }

    public function create(array $params, array $options = []): mixed
    {
        return $this->client->request('POST', '/v1/payouts', $params, $options + ['idempotent' => true]);
    }

    public function createWithVerification(array $params, array $options = []): mixed
    {
        return $this->client->request(
            'POST',
            '/v1/payouts/verify-and-create',
            $params,
            $options + ['idempotent' => true],
        );
    }

    public function retrieve(string $id): mixed
    {
        return $this->client->request('GET', '/v1/payouts/' . rawurlencode($id));
    }

    public function list(array $params = []): mixed
    {
        return $this->client->request('GET', '/v1/payouts' . PayKryptClient::query($params));
    }

    public function stats(): mixed
    {
        return $this->client->request('GET', '/v1/payouts/stats');
    }
}
