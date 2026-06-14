<?php

declare(strict_types=1);

namespace PayKrypt\Resource;

use PayKrypt\PayKryptClient;

final class PaymentIntentsResource
{
    public function __construct(private readonly PayKryptClient $client)
    {
    }

    public function create(array $params, array $options = []): mixed
    {
        return $this->client->request('POST', '/v1/payment-intents', $params, $options + ['idempotent' => true]);
    }

    public function retrieve(string $id): mixed
    {
        return $this->client->request('GET', '/v1/payment-intents/' . rawurlencode($id));
    }

    public function list(array $params = []): mixed
    {
        return $this->client->request('GET', '/v1/payment-intents' . PayKryptClient::query($params));
    }

    public function cancel(string $id): mixed
    {
        return $this->client->request('DELETE', '/v1/payment-intents/' . rawurlencode($id));
    }

    public function refunds(string $id): mixed
    {
        return $this->client->request('GET', '/v1/payment-intents/' . rawurlencode($id) . '/refunds');
    }
}
