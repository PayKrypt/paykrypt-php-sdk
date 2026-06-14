<?php

declare(strict_types=1);

namespace PayKrypt\Tests;

use Psr\Http\Client\ClientExceptionInterface;

final class FakeClientException extends \RuntimeException implements ClientExceptionInterface
{
}
