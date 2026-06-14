<?php

declare(strict_types=1);

namespace PayKrypt\Resource;

use PayKrypt\PayKryptClient;

final class WebhooksResource
{
    public function __construct(private readonly PayKryptClient $client)
    {
    }

    public function register(array $params, array $options = []): mixed
    {
        return $this->client->request('POST', '/v1/webhooks', $params, $options);
    }

    public function list(): mixed
    {
        return $this->client->request('GET', '/v1/webhooks');
    }

    public function delete(string $id): mixed
    {
        return $this->client->request('DELETE', '/v1/webhooks/' . rawurlencode($id));
    }
}
