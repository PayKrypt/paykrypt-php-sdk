<?php

declare(strict_types=1);

namespace PayKrypt\Resource;

use PayKrypt\PayKryptClient;

final class ApiKeysResource
{
    public function __construct(private readonly PayKryptClient $client)
    {
    }

    public function create(array $params): mixed
    {
        return $this->client->request('POST', '/v1/api-keys', $params);
    }

    public function list(): mixed
    {
        return $this->client->request('GET', '/v1/api-keys');
    }

    public function revoke(string $id, string $verifiedMfaToken): mixed
    {
        return $this->client->request('POST', '/v1/api-keys/' . rawurlencode($id) . '/revoke', [
            'verifiedMfaToken' => $verifiedMfaToken,
        ]);
    }

    public function delete(string $id, string $verifiedMfaToken): mixed
    {
        return $this->client->request('DELETE', '/v1/api-keys/' . rawurlencode($id), [
            'verifiedMfaToken' => $verifiedMfaToken,
        ]);
    }
}
