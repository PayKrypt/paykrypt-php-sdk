<?php

declare(strict_types=1);

namespace PayKrypt;

use Psr\Http\Message\MessageInterface;

final class Webhook
{
    private const DEFAULT_TOLERANCE_MS = 300_000;

    private function __construct()
    {
    }

    /**
     * @param array<string, mixed>|object|string $signatureOrHeaders
     * @return array<string, mixed>
     */
    public static function constructEvent(
        string $payload,
        array|object|string $signatureOrHeaders,
        ?string $timestampOrSecret = null,
        ?string $secret = null,
        int $toleranceMs = self::DEFAULT_TOLERANCE_MS,
    ): array {
        if (is_string($signatureOrHeaders)) {
            $signature = $signatureOrHeaders;
            $timestamp = $timestampOrSecret ?? '';
            $webhookSecret = $secret ?? '';
        } else {
            $signature = self::getHeader($signatureOrHeaders, [
                'x-paykrypt-signature',
                'X-PayKrypt-Signature',
                'paykrypt-signature',
                'Paykrypt-Signature',
            ]);
            $timestamp = self::getHeader($signatureOrHeaders, [
                'x-paykrypt-timestamp',
                'X-PayKrypt-Timestamp',
                'paykrypt-timestamp',
                'Paykrypt-Timestamp',
            ]);
            $webhookSecret = $timestampOrSecret ?? '';
        }

        if ($signature === '' || $timestamp === '') {
            throw new WebhookVerificationException('Missing X-PayKrypt-Signature or X-PayKrypt-Timestamp header');
        }
        if ($webhookSecret === '') {
            throw new WebhookVerificationException('Webhook secret is required');
        }
        if (!ctype_digit($timestamp)) {
            throw new WebhookVerificationException('Invalid X-PayKrypt-Timestamp header');
        }

        $age = abs(self::nowMs() - (int) $timestamp);
        if ($age > $toleranceMs) {
            throw new WebhookVerificationException(
                sprintf(
                    'Webhook timestamp too old or too far in the future (age: %dms, tolerance: %dms)',
                    $age,
                    $toleranceMs,
                )
            );
        }

        $expected = hash_hmac('sha256', $timestamp . '.' . $payload, $webhookSecret);
        $normalizedSignature = str_starts_with($signature, 'sha256=')
            ? substr($signature, strlen('sha256='))
            : $signature;

        if (!self::timingSafeHexEqual($normalizedSignature, $expected)) {
            throw new WebhookVerificationException('Webhook signature verification failed');
        }

        try {
            $event = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            throw new WebhookVerificationException('Webhook payload is not valid JSON');
        }

        if (!is_array($event)) {
            throw new WebhookVerificationException('Webhook payload is not a JSON object');
        }

        if (!isset($event['type']) && isset($event['event'])) {
            $event['type'] = $event['event'];
        }

        /** @var array<string, mixed> $event */
        return $event;
    }

    /**
     * @param array<string, mixed>|object $headers
     */
    public static function verifySignature(
        string $payload,
        array|object $headers,
        string $secret,
        int $toleranceMs = self::DEFAULT_TOLERANCE_MS,
    ): bool {
        self::constructEvent($payload, $headers, $secret, null, $toleranceMs);

        return true;
    }

    /**
     * @param array<string, mixed>|object $headers
     * @param list<string> $names
     */
    private static function getHeader(array|object $headers, array $names): string
    {
        if ($headers instanceof MessageInterface) {
            foreach ($names as $name) {
                $value = $headers->getHeaderLine($name);
                if ($value !== '') {
                    return $value;
                }
            }
        }

        if (is_object($headers) && method_exists($headers, 'getHeaderLine')) {
            foreach ($names as $name) {
                $value = $headers->getHeaderLine($name);
                if (is_string($value) && $value !== '') {
                    return $value;
                }
            }
        }

        if (is_object($headers) && method_exists($headers, 'get')) {
            foreach ($names as $name) {
                $value = $headers->get($name);
                if (is_string($value) && $value !== '') {
                    return $value;
                }
            }
        }

        $record = is_array($headers) ? $headers : get_object_vars($headers);
        $lowerCaseMap = [];
        foreach ($record as $key => $value) {
            if (is_string($key)) {
                $lowerCaseMap[strtolower($key)] = $value;
            }
        }

        foreach ($names as $name) {
            $value = $lowerCaseMap[strtolower($name)] ?? null;
            if (is_array($value)) {
                $first = reset($value);
                return is_string($first) ? $first : '';
            }
            if (is_string($value)) {
                return $value;
            }
        }

        return '';
    }

    private static function nowMs(): int
    {
        return (int) floor(microtime(true) * 1000);
    }

    private static function timingSafeHexEqual(string $left, string $right): bool
    {
        if (!preg_match('/^[0-9a-f]+$/i', $left) || !preg_match('/^[0-9a-f]+$/i', $right)) {
            return false;
        }

        return hash_equals(strtolower($right), strtolower($left));
    }
}
