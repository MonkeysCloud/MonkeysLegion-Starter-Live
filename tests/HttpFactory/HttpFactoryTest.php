<?php

declare(strict_types=1);

namespace Tests\HttpFactory;

use MonkeysLegion\Http\Factory\HttpFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;

final class HttpFactoryTest extends TestCase
{
    /** @return array<string, array{int}> */
    public static function statusCodes(): array
    {
        return [
            'HTTP/200' => [200],
            'HTTP/301' => [301],
            'HTTP/404' => [404],
            'HTTP/500' => [500],
        ];
    }

    #[DataProvider('statusCodes')]
    public function testCreateResponse(int $code): void
    {
        $response = (new HttpFactory())->createResponse($code);

        self::assertInstanceOf(ResponseInterface::class, $response);
        self::assertSame($code, $response->getStatusCode());
    }
}
