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

    /**
     * Recent delivery attempts across your endpoints, newest first.
     *
     * Includes the payload that was sent, the HTTP status your endpoint returned, and the
     * attempt number, so a failing integration can be diagnosed without adding logging on your
     * own side. Retries appear as separate rows sharing an eventType and payload, distinguished
     * by attemptNumber.
     *
     * Requires the webhooks:read scope, and works in both live and test mode. The signing
     * secret is never returned.
     *
     * @param array{limit?: int, paymentIntentId?: string} $params
     *        Limit is clamped server side to 1..100 and defaults to 20.
     */
    public function deliveries(array $params = []): mixed
    {
        return $this->client->request('GET', '/v1/webhooks/deliveries' . PayKryptClient::query($params));
    }
}
