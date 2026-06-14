<?php

declare(strict_types=1);

namespace PayKrypt\Resource;

use PayKrypt\PayKryptClient;

final class AssetsResource
{
    public function __construct(private readonly PayKryptClient $client)
    {
    }

    public function list(array $params = []): mixed
    {
        $response = $this->client->request('GET', '/assets' . PayKryptClient::query($params));

        return is_array($response) ? PayKryptClient::unwrapEnvelope($response) : $response;
    }

    public function listByChain(string $chainId): mixed
    {
        $response = $this->client->request('GET', '/assets/chain/' . rawurlencode($chainId));

        return is_array($response) ? PayKryptClient::unwrapEnvelope($response) : $response;
    }
}
