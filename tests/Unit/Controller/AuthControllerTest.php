<?php

declare(strict_types=1);

namespace Tests\Unit\Controller;

use App\Controller\Api\AuthController;
use App\Dto\CreateUserRequest;
use App\Entity\User;
use App\Repository\UserRepository;
use App\Service\UserService;
use MonkeysLegion\Auth\Contract\UserProviderInterface;
use MonkeysLegion\Auth\Service\AuthService;
use MonkeysLegion\Auth\Service\JwtService;
use MonkeysLegion\Auth\Service\PasswordHasher;
use Psr\EventDispatcher\EventDispatcherInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use Tests\Support\JsonResponse;

#[CoversClass(AuthController::class)]
final class AuthControllerTest extends TestCase
{
    private function makeController(
        ?UserRepository $repo = null,
        ?UserProviderInterface $authUsers = null,
    ): AuthController {
        $repo = $repo ?? $this->createMock(UserRepository::class);

        return new AuthController(
            $repo,
            new UserService($repo, $this->createMock(EventDispatcherInterface::class), $this->createMock(LoggerInterface::class)),
            new AuthService(
                $authUsers ?? $this->createStub(UserProviderInterface::class),
                new PasswordHasher(algorithm: PASSWORD_BCRYPT, bcryptCost: 4),
                new JwtService(bin2hex(random_bytes(32))),
            ),
        );
    }

    private function loginRequest(string $email, string $password): ServerRequestInterface
    {
        $request = $this->createStub(ServerRequestInterface::class);
        $request->method('getHeaderLine')->willReturnMap([['Content-Type', 'application/json'], ['User-Agent', '']]);
        $request->method('getParsedBody')->willReturn(['email' => $email, 'password' => $password]);
        return $request;
    }

    #[Test]
    public function loginReturns401OnMissingUser(): void
    {
        $controller = $this->makeController();
        $response = $controller->login($this->loginRequest('bad@test.com', 'password1'));

        $this->assertSame('no-store', $response->getHeaderLine('Cache-Control'));

        $this->assertSame(401, $response->getStatusCode());
        $body = JsonResponse::decode($response);
        $this->assertArrayHasKey('error', $body);
        $this->assertSame('Invalid credentials', $body['error']);
    }

    #[Test]
    public function loginReturns401OnWrongPassword(): void
    {
        $user = new User();
        $user->email = 'test@test.com';
        $user->name = 'Test';
        $user->password_hash = password_hash('correct1', PASSWORD_DEFAULT);

        $authUsers = $this->createStub(UserProviderInterface::class);
        $authUsers->method('findByEmail')->willReturn($user);

        $controller = $this->makeController(authUsers: $authUsers);
        $response = $controller->login($this->loginRequest('test@test.com', 'wrong123'));

        $this->assertSame(401, $response->getStatusCode());
    }

    #[Test]
    public function loginReturns200OnValidCredentials(): void
    {
        $user = new User();
        $user->email = 'test@test.com';
        $user->name = 'Test';
        $user->password_hash = password_hash('correct1', PASSWORD_DEFAULT);

        $ref = new \ReflectionProperty($user, 'id');
        $ref->setValue($user, 5);

        $authUsers = $this->createMock(UserProviderInterface::class);
        $authUsers->expects($this->once())->method('findByEmail')->with('test@test.com')->willReturn($user);

        $controller = $this->makeController(authUsers: $authUsers);
        $response = $controller->login($this->loginRequest(' Test@test.com ', 'correct1'));

        $this->assertSame(200, $response->getStatusCode());
        $body = JsonResponse::decode($response);
        $data = JsonResponse::arrayAt($body, 'data');
        $this->assertSame(5, $data['user_id']);
        $tokens = JsonResponse::arrayAt($data, 'tokens');
        $this->assertSame('Bearer', $tokens['token_type']);
        $this->assertIsString($tokens['access_token']);
        $this->assertIsString($tokens['refresh_token']);
        $this->assertNotSame($tokens['access_token'], $tokens['refresh_token']);
    }

    #[Test]
    public function registerReturns422WhenEmailExists(): void
    {
        $existing = new User();
        $existing->email = 'taken@test.com';
        $existing->name = 'Existing';

        $repo = $this->createMock(UserRepository::class);
        $repo->method('findByEmail')->willReturn($existing);

        $controller = $this->makeController(repo: $repo);
        $response = $controller->register(new CreateUserRequest(
            'taken@test.com',
            'Name',
            'password1',
        ));

        $this->assertSame(422, $response->getStatusCode());
        $body = JsonResponse::decode($response);
        $this->assertSame('Email already registered', JsonResponse::arrayAt($body, 'details')['email']);
    }

    #[Test]
    public function registerReturns201OnSuccess(): void
    {
        $newUser = new User();
        $newUser->email = 'new@test.com';
        $newUser->name = 'New';
        $newUser->password_hash = 'hash';

        $ref = new \ReflectionProperty($newUser, 'id');
        $ref->setValue($newUser, 99);

        $repo = $this->createMock(UserRepository::class);
        $repo->method('findByEmail')->willReturn(null);
        $repo->method('persist');

        $controller = $this->makeController(repo: $repo);
        $response = $controller->register(new CreateUserRequest(
            'new@test.com',
            'New',
            'password1',
        ));

        $this->assertSame(201, $response->getStatusCode());
        $body = JsonResponse::decode($response);
        $this->assertSame('new@test.com', JsonResponse::arrayAt($body, 'data')['email']);
    }

    #[Test]
    public function logoutRequiresAnAccessToken(): void
    {
        $request = $this->createMock(ServerRequestInterface::class);

        $controller = $this->makeController();
        $response = $controller->logout($request);

        $this->assertSame(401, $response->getStatusCode());
    }
}
