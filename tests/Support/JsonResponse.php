<?php

declare(strict_types=1);

namespace Tests\Support;

use PHPUnit\Framework\Assert;
use Psr\Http\Message\ResponseInterface;

final class JsonResponse
{
    /** @return array<array-key, mixed> */
    public static function decode(ResponseInterface $response): array
    {
        $payload = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
        Assert::assertIsArray($payload, 'Expected the JSON response body to decode to an array.');

        return $payload;
    }

    /**
     * @param array<array-key, mixed> $payload
     * @return array<array-key, mixed>
     */
    public static function arrayAt(array $payload, int|string $key): array
    {
        Assert::assertArrayHasKey($key, $payload);
        $value = $payload[$key];
        Assert::assertIsArray($value, sprintf('Expected an array at key "%s".', $key));

        return $value;
    }
}
