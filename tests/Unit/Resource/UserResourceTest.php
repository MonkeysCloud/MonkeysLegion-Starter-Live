<?php

declare(strict_types=1);

namespace Tests\Unit\Resource;

use App\Entity\User;
use App\Resource\UserResource;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Tests\Support\JsonResponse;

#[CoversClass(UserResource::class)]
final class UserResourceTest extends TestCase
{
    private function makeUser(): User
    {
        $user = new User();
        $user->email = 'test@example.com';
        $user->name = 'Jorge';
        $user->password_hash = 'hash';
        $user->markEmailVerified();

        $ref = new \ReflectionProperty($user, 'id');
        $ref->setValue($user, 1);
        $ref = new \ReflectionProperty($user, 'created_at');
        $ref->setValue($user, new \DateTimeImmutable('2026-01-01'));
        $ref = new \ReflectionProperty($user, 'updated_at');
        $ref->setValue($user, new \DateTimeImmutable('2026-01-02'));

        return $user;
    }

    #[Test]
    public function toArrayReturnsCorrectStructure(): void
    {
        $user = $this->makeUser();
        $data = UserResource::toArray($user);

        $this->assertSame(1, $data['id']);
        $this->assertSame('users', $data['type']);
        $this->assertSame('test@example.com', $data['attributes']['email']);
        $this->assertSame('Jorge', $data['attributes']['name']);
        $this->assertTrue($data['attributes']['is_verified']);
        $this->assertSame($user->created_at->format('c'), $data['attributes']['created_at']);
        $this->assertSame($user->updated_at->format('c'), $data['attributes']['updated_at']);
    }

    #[Test]
    public function makeReturnsJsonResponse(): void
    {
        $user = $this->makeUser();
        $response = UserResource::make($user);

        $this->assertSame(200, $response->getStatusCode());
        $this->assertStringContainsString('application/json', $response->getHeaderLine('Content-Type'));

        $body = JsonResponse::decode($response);
        $this->assertArrayHasKey('data', $body);
        $this->assertSame(1, JsonResponse::arrayAt($body, 'data')['id']);
    }

    #[Test]
    public function makeAcceptsCustomStatus(): void
    {
        $user = $this->makeUser();
        $response = UserResource::make($user, 201);

        $this->assertSame(201, $response->getStatusCode());
    }

    #[Test]
    public function collectionReturnsArrayWithMeta(): void
    {
        $users = [$this->makeUser(), $this->makeUser()];
        $response = UserResource::collection($users);

        $this->assertSame(200, $response->getStatusCode());

        $body = JsonResponse::decode($response);
        $this->assertCount(2, JsonResponse::arrayAt($body, 'data'));
        $this->assertSame(2, JsonResponse::arrayAt($body, 'meta')['total']);
    }

    #[Test]
    public function collectionHandlesEmptyArray(): void
    {
        $response = UserResource::collection([]);

        $body = JsonResponse::decode($response);
        $this->assertSame([], JsonResponse::arrayAt($body, 'data'));
        $this->assertSame(0, JsonResponse::arrayAt($body, 'meta')['total']);
    }
}
