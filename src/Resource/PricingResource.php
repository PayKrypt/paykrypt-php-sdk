<?php

declare(strict_types=1);

namespace PayKrypt\Resource;

use PayKrypt\PayKryptClient;

final class PricingResource
{
    public function __construct(private readonly PayKryptClient $client)
    {
    }

    public function rates(array $params = []): mixed
    {
        if (isset($params['symbols']) && is_array($params['symbols'])) {
            $params['symbols'] = implode(',', $params['symbols']);
        }

        $response = $this->client->request('GET', '/v1/pricing/rates' . PayKryptClient::query($params));

        return is_array($response) ? PayKryptClient::unwrapEnvelope($response) : $response;
    }

    public function convert(array $params): mixed
    {
        $response = $this->client->request('GET', '/v1/pricing/convert' . PayKryptClient::query($params));

        return is_array($response) ? PayKryptClient::unwrapEnvelope($response) : $response;
    }

    public function change24h(array $params): mixed
    {
        $response = $this->client->request('GET', '/v1/pricing/change-24h' . PayKryptClient::query($params));

        return is_array($response) ? PayKryptClient::unwrapEnvelope($response) : $response;
    }
}
