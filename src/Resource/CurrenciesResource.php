<?php

declare(strict_types=1);

namespace PayKrypt\Resource;

use PayKrypt\PayKryptClient;

final class CurrenciesResource
{
    public function __construct(private readonly PayKryptClient $client)
    {
    }

    public function list(): mixed
    {
        $response = $this->client->request('GET', '/v1/currencies');

        return is_array($response) ? PayKryptClient::unwrapEnvelope($response) : $response;
    }
}
