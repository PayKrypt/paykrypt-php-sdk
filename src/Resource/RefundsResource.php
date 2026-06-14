<?php

declare(strict_types=1);

namespace PayKrypt\Resource;

use PayKrypt\PayKryptClient;

final class RefundsResource
{
    public function __construct(private readonly PayKryptClient $client)
    {
    }

    public function create(array $params, array $options = []): mixed
    {
        return $this->client->request('POST', '/v1/refunds', $params, $options + ['idempotent' => true]);
    }

    public function createWithVerification(array $params, array $options = []): mixed
    {
        return $this->client->request(
            'POST',
            '/v1/refunds/verify-and-create',
            $params,
            $options + ['idempotent' => true],
        );
    }

    public function retrieve(string $id): mixed
    {
        return $this->client->request('GET', '/v1/refunds/' . rawurlencode($id));
    }

    public function list(array $params = []): mixed
    {
        return $this->client->request('GET', '/v1/refunds' . PayKryptClient::query($params));
    }

    public function stats(): mixed
    {
        return $this->client->request('GET', '/v1/refunds/stats');
    }
}
