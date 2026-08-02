<?php

declare(strict_types=1);

namespace PayKrypt;

use Http\Discovery\Psr17FactoryDiscovery;
use Http\Discovery\Psr18ClientDiscovery;
use PayKrypt\Resource\AddressBookResource;
use PayKrypt\Resource\ApiKeysResource;
use PayKrypt\Resource\AssetsResource;
use PayKrypt\Resource\ConversionsResource;
use PayKrypt\Resource\CurrenciesResource;
use PayKrypt\Resource\MerchantsResource;
use PayKrypt\Resource\PaymentIntentsResource;
use PayKrypt\Resource\PayoutsResource;
use PayKrypt\Resource\PricingResource;
use PayKrypt\Resource\RefundsResource;
use PayKrypt\Resource\TestResource;
use PayKrypt\Resource\WebhooksResource;
use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;

class PayKryptClient
{
    private readonly string $baseUrl;
    private readonly string $apiKey;
    private readonly int $timeout;
    private readonly int $retries;
    private readonly int $retryDelayMs;
    private readonly ClientInterface $httpClient;
    private readonly RequestFactoryInterface $requestFactory;
    private readonly StreamFactoryInterface $streamFactory;

    public readonly PaymentIntentsResource $paymentIntents;
    public readonly PayoutsResource $payouts;
    public readonly RefundsResource $refunds;
    public readonly WebhooksResource $webhooks;
    public readonly AddressBookResource $addressBook;
    public readonly ConversionsResource $conversions;
    public readonly ApiKeysResource $apiKeys;
    public readonly MerchantsResource $merchants;
    public readonly CurrenciesResource $currencies;
    public readonly AssetsResource $assets;
    public readonly PricingResource $pricing;
    /** Simulation controls. Only meaningful for a pk_test_ key. */
    public readonly TestResource $test;

    /**
     * @param array{
     *     apiKey?: string|null,
     *     baseUrl?: string,
     *     timeout?: int,
     *     retries?: int,
     *     retryDelayMs?: int,
     *     client?: ClientInterface,
     *     requestFactory?: RequestFactoryInterface,
     *     streamFactory?: StreamFactoryInterface
     * } $config
     */
    public function __construct(array $config)
    {
        $apiKey = $config['apiKey'] ?? null;
        if (!is_string($apiKey) || $apiKey === '') {
            throw new \InvalidArgumentException('PayKryptClient: apiKey is required');
        }

        $this->apiKey = $apiKey;
        $this->baseUrl = rtrim($config['baseUrl'] ?? 'https://api.paykrypt.io', '/');
        $this->timeout = $config['timeout'] ?? 30_000;
        $this->retries = $config['retries'] ?? 3;
        $this->retryDelayMs = $config['retryDelayMs'] ?? 250;
        $this->httpClient = $config['client'] ?? Psr18ClientDiscovery::find();
        $this->requestFactory = $config['requestFactory'] ?? Psr17FactoryDiscovery::findRequestFactory();
        $this->streamFactory = $config['streamFactory'] ?? Psr17FactoryDiscovery::findStreamFactory();

        $this->paymentIntents = new PaymentIntentsResource($this);
        $this->payouts = new PayoutsResource($this);
        $this->refunds = new RefundsResource($this);
        $this->webhooks = new WebhooksResource($this);
        $this->addressBook = new AddressBookResource($this);
        $this->conversions = new ConversionsResource($this);
        $this->apiKeys = new ApiKeysResource($this);
        $this->merchants = new MerchantsResource($this);
        $this->currencies = new CurrenciesResource($this);
        $this->assets = new AssetsResource($this);
        $this->pricing = new PricingResource($this);
        $this->test = new TestResource($this);
    }

    /**
     * True when this client was constructed with a test-mode key.
     *
     * Shape-based, matching what the API enforces, so it cannot disagree with the server. A
     * pk_test_ key can only authenticate against a sandbox merchant and a live key can only
     * authenticate against a live one; the guard rejects any crossing.
     *
     * Useful as a guard in a test suite. A misconfigured environment variable pointing an
     * integration suite at production is cheap to catch here and expensive to catch later.
     */
    public function isTestMode(): bool
    {
        return str_starts_with($this->apiKey, 'pk_test_');
    }

    /**
     * @param array<string, mixed>|null $body
     * @param array{idempotencyKey?: string, headers?: array<string, string>, idempotent?: bool} $options
     */
    public function request(string $method, string $path, ?array $body = null, array $options = []): mixed
    {
        $idempotencyKey = !empty($options['idempotent'])
            ? ($options['idempotencyKey'] ?? self::uuidV4())
            : ($options['idempotencyKey'] ?? null);
        $retryAllowed = self::isReadMethod($method) || is_string($idempotencyKey);

        $headers = array_merge([
            'Authorization' => 'Bearer ' . $this->apiKey,
            'Accept' => 'application/json',
        ], $options['headers'] ?? []);

        if ($body !== null) {
            $headers['Content-Type'] = 'application/json';
        }
        if (is_string($idempotencyKey) && $idempotencyKey !== '') {
            $headers['Idempotency-Key'] = $idempotencyKey;
        }

        $payload = $body === null ? null : json_encode($body, JSON_THROW_ON_ERROR);
        $lastError = null;

        for ($attempt = 0; $attempt <= $this->retries; $attempt++) {
            try {
                $response = $this->send($method, $path, $headers, $payload);

                if ($response->getStatusCode() >= 200 && $response->getStatusCode() < 300) {
                    return $this->parseResponse($response);
                }

                if ($attempt < $this->retries && $retryAllowed && self::isRetryableStatus($response->getStatusCode())) {
                    self::delay($this->getRetryDelay($response, $attempt));
                    continue;
                }

                throw $this->buildApiException($response);
            } catch (PayKryptApiException $exception) {
                if (!$exception instanceof PayKryptTimeoutException) {
                    throw $exception;
                }

                $lastError = $exception;
                if ($attempt < $this->retries && $retryAllowed) {
                    self::delay($this->retryDelayMs * (2 ** $attempt));
                    continue;
                }

                throw $exception;
            } catch (ClientExceptionInterface $exception) {
                $lastError = $this->normalizeTransportException($exception);
                if ($attempt < $this->retries && $retryAllowed) {
                    self::delay($this->retryDelayMs * (2 ** $attempt));
                    continue;
                }

                throw $lastError;
            }
        }

        throw $lastError instanceof \Throwable
            ? $lastError
            : new PayKryptException('PayKrypt request failed');
    }

    /**
     * @param array<string, string> $headers
     */
    private function send(string $method, string $path, array $headers, ?string $payload): ResponseInterface
    {
        $request = $this->requestFactory->createRequest($method, $this->baseUrl . $path);

        foreach ($headers as $name => $value) {
            $request = $request->withHeader($name, $value);
        }

        if ($payload !== null) {
            $request = $request->withBody($this->streamFactory->createStream($payload));
        }

        $start = microtime(true);
        $response = $this->httpClient->sendRequest($request);
        $elapsedMs = (int) floor((microtime(true) - $start) * 1000);

        if ($this->timeout > 0 && $elapsedMs > $this->timeout) {
            throw new PayKryptTimeoutException();
        }

        return $response;
    }

    private function parseResponse(ResponseInterface $response): mixed
    {
        if ($response->getStatusCode() === 204) {
            return null;
        }

        $text = (string) $response->getBody();
        if ($text === '') {
            return null;
        }

        try {
            return json_decode($text, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return $text;
        }
    }

    private function buildApiException(ResponseInterface $response): PayKryptApiException
    {
        $parsed = $this->parseResponse($response);
        $details = self::extractErrorDetails($parsed);
        $fallback = $response->getReasonPhrase() !== ''
            ? $response->getReasonPhrase()
            : 'HTTP ' . $response->getStatusCode();

        return new PayKryptApiException(
            $details['message'] ?? $fallback,
            $response->getStatusCode(),
            $details['code'] ?? null,
            $details['type'] ?? null,
            $details['param'] ?? null,
            $details['docUrl'] ?? null,
            $parsed,
        );
    }

    /**
     * @return array{message?: string, code?: string, type?: string, param?: string, docUrl?: string}
     */
    private static function extractErrorDetails(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }

        $nested = isset($value['error']) && is_array($value['error']) ? $value['error'] : null;
        $source = $nested ?? $value;
        $message = self::normalizeMessage($source['message'] ?? null)
            ?? self::normalizeMessage($value['message'] ?? null);

        $details = [];
        if ($message !== null) {
            $details['message'] = $message;
        }

        foreach (
            [
            'code' => $source['code'] ?? $value['code'] ?? null,
            'type' => $source['type'] ?? $source['error'] ?? $value['error'] ?? null,
            'param' => $source['param'] ?? null,
            'docUrl' => $source['doc_url'] ?? $source['docUrl'] ?? null,
            ] as $key => $candidate
        ) {
            if (is_string($candidate)) {
                $details[$key] = $candidate;
            }
        }

        /** @var array{message?: string, code?: string, type?: string, param?: string, docUrl?: string} $details */
        return $details;
    }

    private static function normalizeMessage(mixed $value): ?string
    {
        if (is_string($value)) {
            return $value;
        }
        if (
            is_array($value)
            && array_reduce($value, fn (bool $ok, mixed $item): bool => $ok && is_string($item), true)
        ) {
            return implode(', ', $value);
        }

        return null;
    }

    private function normalizeTransportException(ClientExceptionInterface $exception): PayKryptException
    {
        $message = strtolower($exception->getMessage());
        if (str_contains($message, 'timeout') || str_contains($message, 'timed out')) {
            return new PayKryptTimeoutException();
        }

        return new PayKryptException('PayKrypt request failed: ' . $exception->getMessage(), 0, $exception);
    }

    private static function isReadMethod(string $method): bool
    {
        return in_array(strtoupper($method), ['GET', 'HEAD', 'OPTIONS'], true);
    }

    private static function isRetryableStatus(int $status): bool
    {
        return $status === 408 || $status === 429 || $status >= 500;
    }

    private function getRetryDelay(ResponseInterface $response, int $attempt): int
    {
        $retryAfter = $response->getHeaderLine('Retry-After');
        if ($retryAfter !== '' && ctype_digit($retryAfter)) {
            return ((int) $retryAfter) * 1000;
        }

        return $this->retryDelayMs * (2 ** $attempt);
    }

    private static function delay(int $milliseconds): void
    {
        if ($milliseconds > 0) {
            usleep($milliseconds * 1000);
        }
    }

    public static function query(array $params): string
    {
        $filtered = [];
        foreach ($params as $key => $value) {
            if ($value !== null) {
                $filtered[$key] = is_bool($value) ? ($value ? 'true' : 'false') : $value;
            }
        }

        $query = http_build_query($filtered, '', '&', PHP_QUERY_RFC3986);

        return $query === '' ? '' : '?' . $query;
    }

    /**
     * @param array<string, mixed> $envelope
     */
    public static function unwrapEnvelope(array $envelope): mixed
    {
        if (($envelope['success'] ?? false) !== true) {
            $message = is_string($envelope['error'] ?? null)
                ? $envelope['error']
                : 'PayKrypt API returned an unsuccessful response';

            throw new PayKryptApiException($message, 500, 'api_unsuccessful_response', response: $envelope);
        }

        return $envelope['data'] ?? null;
    }

    private static function uuidV4(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }
}
