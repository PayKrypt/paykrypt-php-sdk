<?php

declare(strict_types=1);

namespace PayKrypt\Resource;

use PayKrypt\PayKryptClient;

final class AddressBookResource
{
    public function __construct(private readonly PayKryptClient $client)
    {
    }

    public function create(array $params): mixed
    {
        return $this->client->request('POST', '/v1/address-book', $params);
    }

    public function list(array $params = []): mixed
    {
        return $this->client->request('GET', '/v1/address-book' . PayKryptClient::query($params));
    }

    public function retrieve(string $id): mixed
    {
        return $this->client->request('GET', '/v1/address-book/' . rawurlencode($id));
    }

    public function delete(string $id): mixed
    {
        return $this->client->request('DELETE', '/v1/address-book/' . rawurlencode($id));
    }

    public function whitelist(string $id, string $verifiedMfaToken): mixed
    {
        return $this->client->request('POST', '/v1/address-book/' . rawurlencode($id) . '/whitelist', [
            'verifiedMfaToken' => $verifiedMfaToken,
        ]);
    }

    public function unwhitelist(string $id, string $verifiedMfaToken): mixed
    {
        return $this->client->request('POST', '/v1/address-book/' . rawurlencode($id) . '/unwhitelist', [
            'verifiedMfaToken' => $verifiedMfaToken,
        ]);
    }
}
