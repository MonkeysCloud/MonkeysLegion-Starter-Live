<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Controller\BrowserSessionController;
use App\Controller\BrowserTotpController;
use App\Service\TotpEnrollment;
use Laminas\Diactoros\ServerRequest;
use Laminas\Diactoros\Uri;
use MonkeysLegion\Auth\Guard\AuthManager;
use MonkeysLegion\Auth\Guard\SessionGuard;
use MonkeysLegion\Auth\RateLimit\InMemoryRateLimiter;
use MonkeysLegion\Auth\Service\AuthService;
use MonkeysLegion\Auth\Service\JwtService;
use MonkeysLegion\Auth\Service\PasswordHasher;
use MonkeysLegion\Auth\Storage\InMemoryTokenStorage;
use MonkeysLegion\Auth\TwoFactor\TotpProvider;
use MonkeysLegion\Database\Contracts\ConnectionInterface;
use MonkeysLegion\DI\Container;
use MonkeysLegion\Encryption\Encrypter;
use MonkeysLegion\Encryption\Key\Key;
use MonkeysLegion\Framework\Auth\DatabaseUserProvider;
use MonkeysLegion\Http\Middleware\SessionCsrfMiddleware;
use MonkeysLegion\Http\MiddlewareDispatcher;
use MonkeysLegion\Router\ControllerScanner;
use MonkeysLegion\Router\RouteCollection;
use MonkeysLegion\Router\Router;
use MonkeysLegion\Session\Drivers\FileDriver;
use MonkeysLegion\Session\Middleware\SessionMiddleware;
use MonkeysLegion\Session\SessionManager;
use MonkeysLegion\Template\Compiler;
use MonkeysLegion\Template\Loader;
use MonkeysLegion\Template\Parser;
use MonkeysLegion\Template\Renderer;
use PDO;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

final class BrowserTotpTest extends TestCase
{
    private const string ORIGIN = 'https://live.example.test';
    private const string SETTINGS = '/account/two-factor';

    public function testBrowserAuthenticatorLifecycle(): void
    {
        $dir = sys_get_temp_dir() . '/ml-live-totp-' . bin2hex(random_bytes(8));
        self::assertTrue(mkdir($dir, 0700));
        try {
            $previousContainer = Container::instance();
        } catch (\MonkeysLegion\DI\Exceptions\ServiceResolveException) {
            $previousContainer = null;
        }
        try {
            $db = new PDO('sqlite::memory:');
            $db->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, email TEXT, password_hash TEXT, '
                . 'token_version INTEGER, two_factor_secret TEXT, remember_token TEXT, email_verified_at TEXT)');
            $root = dirname(__DIR__, 2);
            $db->exec((string) file_get_contents($root . '/database/migrations/totp-enrollment.sql'));
            $credentials = ['email' => 'member@example.test', 'password' => 'fixture-password'];
            $db->prepare('INSERT INTO users VALUES (1, ?, ?, 1, NULL, ?, ?)')->execute([
                $credentials['email'], password_hash($credentials['password'], PASSWORD_BCRYPT, ['cost' => 4]), str_repeat('a', 64), '2026-01-01 00:00:00',
            ]);
            $connection = $this->createStub(ConnectionInterface::class);
            $connection->method('pdo')->willReturn($db);
            $users = new DatabaseUserProvider($connection, passwordColumn: 'password_hash');
            $totp = new TotpProvider();
            $encrypter = new Encrypter(Key::fromRaw(random_bytes(32)));
            $state = new InMemoryTokenStorage();
            $limit = new InMemoryRateLimiter();
            $passwords = new PasswordHasher(algorithm: PASSWORD_BCRYPT, bcryptCost: 4);
            $auth = new AuthService(
                $users,
                $passwords,
                new JwtService(bin2hex(random_bytes(32))),
                $state,
                $limit,
                $totp,
                challengeReplayStore: $state,
                totpReplayStore: $state,
            );
            $enrollment = new TotpEnrollment($connection, $passwords, $totp, $encrypter);
            $parser = new Parser();
            $views = new Renderer($parser, new Compiler($parser), new Loader($root . '/resources/views', $dir), false, $dir);
            $router = new Router(new RouteCollection());
            (new ControllerScanner($router))->scan($root . '/app/Controller');
            $endpoint = new readonly class ($router) implements RequestHandlerInterface {
                public function __construct(private Router $router)
                {
                }
                public function handle(ServerRequestInterface $request): ResponseInterface
                {
                    return $this->router->dispatch($request);
                }
            };
            $send = static function (ServerRequestInterface $request) use (
                $dir,
                $users,
                $auth,
                $enrollment,
                $limit,
                $state,
                $views,
                $connection,
                $encrypter,
                $router,
                $endpoint,
            ): ResponseInterface {
                $session = new SessionManager(new FileDriver($dir));
                $guards = new AuthManager('session')->register('session', new SessionGuard($session, $users));
                $container = new Container([
                    ConnectionInterface::class => $connection,
                    Encrypter::class => $encrypter,
                    BrowserSessionController::class => new BrowserSessionController($auth, $guards, $views),
                    BrowserTotpController::class => new BrowserTotpController($guards, $enrollment, $limit, $state, $views),
                ]);
                Container::setInstance($container);
                $router->setContainer($container);
                return new MiddlewareDispatcher([
                    new SessionMiddleware($session),
                    new SessionCsrfMiddleware(
                        sessionToken: static fn (): string => $session->token(),
                        origin: self::ORIGIN,
                    ),
                ], $endpoint)->handle($request);
            };
            $request = static function (
                string $path,
                string &$cookie,
                ?array $form = null,
                string $origin = self::ORIGIN,
            ) use ($send): ResponseInterface {
                $req = new ServerRequest(uri: new Uri(self::ORIGIN . $path), method: $form === null ? 'GET' : 'POST');
                $response = $send($req->withCookieParams(['ml_session' => $cookie])->withParsedBody($form)->withHeader('Origin', $origin));
                if (preg_match('/\bml_session=([a-f0-9]{40});/', $response->getHeaderLine('Set-Cookie'), $match)) {
                    $cookie = $match[1];
                }
                return $response;
            };
            $login = static function (string &$cookie) use ($request, $credentials): ResponseInterface {
                $csrf = self::csrf($request('/sign-in', $cookie));
                return $request('/sign-in', $cookie, $credentials + ['_csrf' => $csrf]);
            };
            $verify = static function (string &$cookie, string $code) use ($request): ResponseInterface {
                $csrf = self::csrf($request('/sign-in/two-factor', $cookie));
                return $request('/sign-in/two-factor', $cookie, ['code' => $code, '_csrf' => $csrf]);
            };

            $cookie = $other = '';
            self::assertSame('/sign-in', $request(self::SETTINGS, $cookie)->getHeaderLine('Location'));
            self::assertSame('/account', $login($cookie)->getHeaderLine('Location'));
            self::assertSame('/account', $login($other)->getHeaderLine('Location'));
            $csrf = self::csrf($request(self::SETTINGS, $cookie));
            $proof = ['password' => $credentials['password']];
            self::assertSame(419, $request(self::SETTINGS . '/begin', $cookie, $proof)->getStatusCode());
            self::assertSame(419, $request(self::SETTINGS . '/begin', $cookie, $proof + ['_csrf' => $csrf], 'https://other.test')->getStatusCode());
            self::assertSame(422, $request(self::SETTINGS . '/begin', $cookie, ['password' => 'incorrect', '_csrf' => $csrf])->getStatusCode());
            $setup = $request(self::SETTINGS . '/begin', $cookie, $proof + ['_csrf' => $csrf]);
            self::assertSame('private, no-store', $setup->getHeaderLine('Cache-Control'));
            self::assertSame(1, preg_match('/id="setup-key">([A-Z2-7]+)</', (string) $setup->getBody(), $match));
            $secret = $match[1];
            self::assertNull($db->query('SELECT two_factor_secret FROM users')->fetchColumn());
            self::assertStringNotContainsString($secret, $db->query('SELECT secret_ciphertext FROM auth_totp_enrollments')->fetchColumn());
            $generate = new \ReflectionMethod($totp, 'generateCode');
            // Leave time for all assertions before the TOTP window changes.
            if (time() % 30 >= 28) {
                sleep(30 - time() % 30);
            }
            $step = intdiv(time(), 30);
            $totpCode = $generate->invoke($totp, $secret, $step - 1);
            $confirm = ['code' => $totpCode, '_csrf' => $csrf];
            self::assertSame(422, $request(self::SETTINGS . '/confirm', $other, [
                'code' => $totpCode, '_csrf' => self::csrf($request(self::SETTINGS, $other)),
            ])->getStatusCode());
            $db->exec('UPDATE auth_totp_enrollments SET expires_at = 1');
            self::assertSame(422, $request(self::SETTINGS . '/confirm', $cookie, $confirm)->getStatusCode());
            $db->exec('UPDATE auth_totp_enrollments SET expires_at = ' . (time() + 60));
            self::assertSame(419, $request(self::SETTINGS . '/confirm', $cookie, ['code' => $totpCode])->getStatusCode());
            $oldCookie = $cookie;
            $completed = $request(self::SETTINGS . '/confirm', $cookie, $confirm);
            $codes = self::codes($completed);
            self::assertNotSame($oldCookie, $cookie);
            self::assertStringStartsWith('enc:v1:', $db->query('SELECT two_factor_secret FROM users')->fetchColumn());
            self::assertNull($db->query('SELECT remember_token FROM users')->fetchColumn());
            $digests = $db->query('SELECT digest FROM auth_totp_recovery_codes')->fetchAll(PDO::FETCH_COLUMN);
            self::assertEqualsCanonicalizing(array_map(static fn (string $code): string => hash('sha256', $code), $codes), $digests);
            self::assertSame('/sign-in', $request(self::SETTINGS, $other)->getHeaderLine('Location'));
            self::assertSame('/sign-in', $request(self::SETTINGS, $cookie)->getHeaderLine('Location'));
            self::assertStringNotContainsString($codes[0], (string) $request('/sign-in', $cookie)->getBody());

            self::assertSame('/sign-in/two-factor', $login($cookie)->getHeaderLine('Location'));
            self::assertSame('/sign-in', $request(self::SETTINGS, $cookie)->getHeaderLine('Location'));
            self::assertSame(401, $verify($cookie, $totpCode)->getStatusCode());
            self::assertSame('/sign-in/two-factor', $login($cookie)->getHeaderLine('Location'));
            self::assertSame('/account', $verify($cookie, strtolower($codes[0]))->getHeaderLine('Location'));
            self::assertSame(7, (int) $db->query('SELECT COUNT(*) FROM auth_totp_recovery_codes')->fetchColumn());
            self::assertSame('/sign-in/two-factor', $login($other)->getHeaderLine('Location'));
            self::assertSame(401, $verify($other, $codes[0])->getStatusCode());

            $manage = $proof + ['code' => $generate->invoke($totp, $secret, $step), '_csrf' => self::csrf($request(self::SETTINGS, $cookie))];
            self::assertSame(422, $request(self::SETTINGS . '/disable', $cookie, ['code' => $codes[1]] + $manage)->getStatusCode());
            $incorrect = ['password' => 'incorrect'] + $manage;
            self::assertSame(422, $request(self::SETTINGS . '/recovery-codes', $cookie, $incorrect)->getStatusCode());
            $replacement = self::codes($request(self::SETTINGS . '/recovery-codes', $cookie, $manage));
            self::assertSame('/sign-in/two-factor', $login($cookie)->getHeaderLine('Location'));
            self::assertSame(401, $verify($cookie, $codes[1])->getStatusCode());
            self::assertSame('/account', $verify($cookie, $replacement[0])->getHeaderLine('Location'));
            $manage['_csrf'] = self::csrf($request(self::SETTINGS, $cookie));
            self::assertSame(422, $request(self::SETTINGS . '/disable', $cookie, $manage)->getStatusCode());
            $manage['code'] = $generate->invoke($totp, $secret, $step + 1);
            self::assertStringContainsString('protection is disabled', (string) $request(self::SETTINGS . '/disable', $cookie, $manage)->getBody());
            self::assertNull($db->query('SELECT two_factor_secret FROM users')->fetchColumn());
            self::assertSame(0, (int) $db->query('SELECT COUNT(*) FROM auth_totp_recovery_codes')->fetchColumn());
            self::assertSame('/account', $login($cookie)->getHeaderLine('Location'));
            $proof['_csrf'] = self::csrf($request(self::SETTINGS, $cookie));
            self::assertSame(429, $request(self::SETTINGS . '/begin', $cookie, $proof)->getStatusCode());
        } finally {
            $previousContainer === null ? Container::resetInstance() : Container::setInstance($previousContainer);
            foreach (new \FilesystemIterator($dir) as $file) {
                unlink($file->getPathname());
            }
            rmdir($dir);
        }
    }

    private static function csrf(ResponseInterface $response): string
    {
        self::assertSame(200, $response->getStatusCode());
        self::assertSame(1, preg_match('/name="_csrf" value="([a-f0-9]+)"/', (string) $response->getBody(), $match));
        return $match[1];
    }

    /** @return list<string> */
    private static function codes(ResponseInterface $response): array
    {
        self::assertSame(200, $response->getStatusCode());
        self::assertSame('private, no-store', $response->getHeaderLine('Cache-Control'));
        self::assertSame(8, preg_match_all('/<code>([A-F0-9]{32})<\/code>/', (string) $response->getBody(), $matches));
        return $matches[1];
    }
}
