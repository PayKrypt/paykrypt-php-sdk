<?php

declare(strict_types=1);

namespace PayKrypt\Resource;

use PayKrypt\PayKryptClient;

final class ConversionsResource
{
    public function __construct(private readonly PayKryptClient $client)
    {
    }

    public function convert(array $params, array $options = []): mixed
    {
        return $this->client->request('POST', '/v1/conversions', $params, $options + ['idempotent' => true]);
    }

    public function preview(array $params): mixed
    {
        return $this->client->request('POST', '/v1/conversions/preview', $params);
    }

    public function list(array $params = []): mixed
    {
        return $this->client->request('GET', '/v1/conversions' . PayKryptClient::query($params));
    }

    public function stats(): mixed
    {
        return $this->client->request('GET', '/v1/conversions/stats');
    }
}
