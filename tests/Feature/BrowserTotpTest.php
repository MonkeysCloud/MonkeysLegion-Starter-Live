<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Controller\BrowserAccountController;
use App\Controller\BrowserSessionController;
use App\Controller\BrowserTotpController;
use App\Service\AccountDeletion;
use App\Service\BrowserIdentity;
use App\Service\BrowserSessions;
use App\Service\StarterAccountService;
use App\Service\TotpEnrollment;
use Laminas\Diactoros\ServerRequest;
use Laminas\Diactoros\Uri;
use MonkeysLegion\Auth\Guard\AuthManager;
use MonkeysLegion\Auth\Guard\SessionGuard;
use MonkeysLegion\Auth\RateLimit\InMemoryRateLimiter;
use MonkeysLegion\Auth\Service\AccountAction;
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
use MonkeysLegion\Mlc\Config;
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
use Psr\Log\NullLogger;
use Tests\Support\DatabaseQuery;

final class BrowserTotpTest extends TestCase
{
    private const string ORIGIN = 'https://live.example.test';
    private const string SETTINGS = '/account/two-factor';

    private const string MEMBER = 'member@example.test';
    private const string PASSWORD = 'fixture-password';

    private function withBrowserFixture(callable $test): void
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
            $db->exec('PRAGMA foreign_keys = ON');
            $db->exec('CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, email TEXT UNIQUE, password_hash TEXT, '
                . 'token_version INTEGER, two_factor_secret TEXT, remember_token TEXT, email_verified_at TEXT, updated_at TEXT)');
            $root = dirname(__DIR__, 2);
            foreach (['database/migrations/totp-enrollment.sql', 'database/migrations/browser-sessions.sql',
                'vendor/monkeyscloud/monkeyslegion-auth/migrations/account-actions.sql'] as $migration) {
                $db->exec((string) file_get_contents($root . '/' . $migration));
            }
            $insert = $db->prepare('INSERT INTO users VALUES (?, ?, ?, 1, NULL, ?, ?, CURRENT_TIMESTAMP)');
            foreach ([1 => self::MEMBER, 10 => 'other@example.test'] as $id => $email) {
                $insert->execute([
                    $id, $email, password_hash(self::PASSWORD, PASSWORD_BCRYPT, ['cost' => 4]),
                    str_repeat('a', 64), '2026-01-01 00:00:00',
                ]);
            }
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
            $config = new Config(['app' => ['key' => 'base64:' . base64_encode(random_bytes(32))]]);
            $accounts = new StarterAccountService($connection, $passwords, $config);
            $devices = new BrowserSessions($connection, $config);
            $deletion = new AccountDeletion($connection, $passwords, $totp, $encrypter, $state);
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
                $devices,
                $deletion,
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
                $identity = new BrowserIdentity($guards, $devices);
                $container = new Container([
                    ConnectionInterface::class => $connection,
                    Encrypter::class => $encrypter,
                    BrowserSessionController::class => new BrowserSessionController($auth, $identity, $views),
                    BrowserTotpController::class => new BrowserTotpController($identity, $enrollment, $limit, $state, $views),
                    BrowserAccountController::class => new BrowserAccountController(
                        $identity,
                        $devices,
                        $deletion,
                        $limit,
                        $views,
                        new NullLogger(),
                    ),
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
                string $agent = 'Fixture browser',
            ) use ($send): ResponseInterface {
                $req = new ServerRequest(uri: new Uri(self::ORIGIN . $path), method: $form === null ? 'GET' : 'POST');
                $response = $send($req->withCookieParams(['ml_session' => $cookie])->withParsedBody($form)
                    ->withHeader('Origin', $origin)->withHeader('User-Agent', $agent));
                if (preg_match('/\bml_session=([a-f0-9]{40});/', $response->getHeaderLine('Set-Cookie'), $match)) {
                    $cookie = $match[1];
                }
                return $response;
            };
            $login = static function (string &$cookie, string $email = self::MEMBER, string $agent = 'Fixture browser') use ($request): ResponseInterface {
                $csrf = self::csrf($request('/sign-in', $cookie));
                return $request('/sign-in', $cookie, ['email' => $email, 'password' => self::PASSWORD, '_csrf' => $csrf], agent: $agent);
            };
            $verify = static function (string &$cookie, string $code) use ($request): ResponseInterface {
                $csrf = self::csrf($request('/sign-in/two-factor', $cookie));
                return $request('/sign-in/two-factor', $cookie, ['code' => $code, '_csrf' => $csrf]);
            };

            $test($db, $request, $login, $verify, $accounts, $totp, $encrypter);
        } finally {
            $previousContainer === null ? Container::resetInstance() : Container::setInstance($previousContainer);
            foreach (new \FilesystemIterator($dir) as $file) {
                unlink($file instanceof \SplFileInfo ? $file->getPathname() : $file);
            }
            rmdir($dir);
        }
    }

    public function testBrowserAuthenticatorLifecycle(): void
    {
        $this->withBrowserFixture(static function (PDO $db, callable $request, callable $login, callable $verify, StarterAccountService $accounts, TotpProvider $totp): void {
            $cookie = $other = '';
            self::assertSame('/sign-in', $request(self::SETTINGS, $cookie)->getHeaderLine('Location'));
            self::assertSame('/account', $login($cookie)->getHeaderLine('Location'));
            self::assertSame('/account', $login($other)->getHeaderLine('Location'));
            $csrf = self::csrf($request(self::SETTINGS, $cookie));
            $proof = ['password' => self::PASSWORD];
            self::assertSame(419, $request(self::SETTINGS . '/begin', $cookie, $proof)->getStatusCode());
            self::assertSame(419, $request(self::SETTINGS . '/begin', $cookie, $proof + ['_csrf' => $csrf], 'https://other.test')->getStatusCode());
            self::assertSame(422, $request(self::SETTINGS . '/begin', $cookie, ['password' => 'incorrect', '_csrf' => $csrf])->getStatusCode());
            $setup = $request(self::SETTINGS . '/begin', $cookie, $proof + ['_csrf' => $csrf]);
            self::assertSame('private, no-store', $setup->getHeaderLine('Cache-Control'));
            self::assertSame(1, preg_match('/id="setup-key">([A-Z2-7]+)</', (string) $setup->getBody(), $match));
            $secret = $match[1] ?? self::fail('Expected a setup key in the enrollment form.');
            self::assertNull(DatabaseQuery::run($db, 'SELECT two_factor_secret FROM users WHERE id = 1')->fetchColumn());
            $ciphertext = DatabaseQuery::run($db, 'SELECT secret_ciphertext FROM auth_totp_enrollments')->fetchColumn();
            self::assertIsString($ciphertext);
            self::assertStringNotContainsString($secret, $ciphertext);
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
            $storedSecret = DatabaseQuery::fetchString($db, 'SELECT two_factor_secret FROM users WHERE id = 1');
            self::assertStringStartsWith('enc:v1:', $storedSecret);
            self::assertNull(DatabaseQuery::run($db, 'SELECT remember_token FROM users WHERE id = 1')->fetchColumn());
            $digests = DatabaseQuery::run($db, 'SELECT digest FROM auth_totp_recovery_codes')->fetchAll(PDO::FETCH_COLUMN);
            self::assertEqualsCanonicalizing(array_map(static fn (string $code): string => hash('sha256', $code), $codes), $digests);
            self::assertSame('/sign-in', $request(self::SETTINGS, $other)->getHeaderLine('Location'));
            self::assertSame('/sign-in', $request(self::SETTINGS, $cookie)->getHeaderLine('Location'));
            self::assertStringNotContainsString($codes[0], (string) $request('/sign-in', $cookie)->getBody());

            self::assertSame('/sign-in/two-factor', $login($cookie)->getHeaderLine('Location'));
            self::assertSame('/sign-in', $request(self::SETTINGS, $cookie)->getHeaderLine('Location'));
            self::assertSame(401, $verify($cookie, $totpCode)->getStatusCode());
            self::assertSame('/sign-in/two-factor', $login($cookie)->getHeaderLine('Location'));
            self::assertSame('/account', $verify($cookie, strtolower($codes[0]))->getHeaderLine('Location'));
            self::assertSame(7, (int) DatabaseQuery::run($db, 'SELECT COUNT(*) FROM auth_totp_recovery_codes')->fetchColumn());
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
            self::assertNull(DatabaseQuery::run($db, 'SELECT two_factor_secret FROM users WHERE id = 1')->fetchColumn());
            self::assertSame(0, (int) DatabaseQuery::run($db, 'SELECT COUNT(*) FROM auth_totp_recovery_codes')->fetchColumn());
            self::assertSame('/account', $login($cookie)->getHeaderLine('Location'));
            $proof['_csrf'] = self::csrf($request(self::SETTINGS, $cookie));
            self::assertSame(429, $request(self::SETTINGS . '/begin', $cookie, $proof)->getStatusCode());
        });
    }

    public function testActiveSessionsAreOwnedRevocableAndExpire(): void
    {
        $this->withBrowserFixture(static function (PDO $db, callable $request, callable $login, callable $verify, StarterAccountService $accounts): void {
            $path = '/account/sessions';
            $current = $second = $foreign = $guest = '';
            self::assertSame('/sign-in', $request($path, $guest)->getHeaderLine('Location'));
            self::assertSame('/account', $login($current, agent: 'First browser')->getHeaderLine('Location'));
            self::assertSame('/account', $login($second, agent: '<b>Second browser</b>')->getHeaderLine('Location'));
            self::assertSame('/account', $login($foreign, 'other@example.test', 'Foreign browser')->getHeaderLine('Location'));
            $listed = $request($path, $current);
            $html = (string) $listed->getBody();
            self::assertSame('private, no-store', $listed->getHeaderLine('Cache-Control'));
            self::assertStringContainsString('This browser', $html);
            self::assertStringContainsString('&lt;b&gt;Second browser&lt;/b&gt;', $html);
            self::assertStringNotContainsString('Foreign browser', $html);
            self::assertStringNotContainsString($second, $html);
            self::assertStringNotContainsString(hash('sha256', $second), $html);
            self::assertSame(1, preg_match('/name="device" value="([a-f0-9]{32})"/', $html, $match));
            $device = $match[1] ?? self::fail('Expected a device ID in the session list.');
            $csrf = self::csrf($listed);
            $revoke = $path . '/revoke';
            $otherId = DatabaseQuery::run($db, 'SELECT id FROM auth_browser_sessions WHERE user_id = 10')->fetchColumn();
            $currentId = DatabaseQuery::run($db, "SELECT id FROM auth_browser_sessions WHERE user_agent = 'First browser'")->fetchColumn();
            self::assertSame(419, $request($revoke, $current, ['device' => $device])->getStatusCode());
            self::assertSame(419, $request($revoke, $current, ['device' => $device, '_csrf' => $csrf], 'https://elsewhere.test')->getStatusCode());
            foreach ([$otherId, $currentId, str_repeat('0', 32)] as $id) {
                self::assertSame(404, $request($revoke, $current, ['device' => $id, '_csrf' => $csrf])->getStatusCode());
            }
            $data = ['device' => $device, '_csrf' => $csrf];
            self::assertSame($path, $request($revoke, $current, $data)->getHeaderLine('Location'));
            self::assertSame(404, $request($revoke, $current, $data)->getStatusCode());
            self::assertSame('/sign-in', $request(self::SETTINGS, $second)->getHeaderLine('Location'));
            self::assertSame(200, $request('/account', $current)->getStatusCode());
            self::assertSame(200, $request('/account', $foreign)->getStatusCode());

            self::assertSame('/account', $login($second, agent: 'Expiring browser')->getHeaderLine('Location'));
            $db->exec("UPDATE auth_browser_sessions SET last_seen_at = 1 WHERE user_agent = 'Expiring browser'");
            self::assertSame(200, $request('/account', $second)->getStatusCode());
            self::assertGreaterThan(1, (int) DatabaseQuery::run($db, "SELECT last_seen_at FROM auth_browser_sessions WHERE user_agent = 'Expiring browser'")->fetchColumn());
            $db->exec("UPDATE auth_browser_sessions SET expires_at = 1 WHERE user_agent = 'Expiring browser'");
            self::assertStringNotContainsString('Expiring browser', (string) $request($path, $current)->getBody());
            self::assertSame('/sign-in', $request('/account', $second)->getHeaderLine('Location'));

            self::assertSame('/account', $login($second)->getHeaderLine('Location'));
            $reset = $accounts->issueForEmail(AccountAction::ResetPassword, self::MEMBER);
            self::assertIsString($reset);
            self::assertTrue($accounts->resetPassword($reset, 'Changed-fixture-password!'));
            self::assertSame('/sign-in', $request($path, $current)->getHeaderLine('Location'));
            self::assertSame('/sign-in', $request('/account/delete', $second)->getHeaderLine('Location'));
            self::assertSame(200, $request($path, $foreign)->getStatusCode());
        });
    }

    public function testHardDeletionRollsBackAndDoesNotTouchAnotherAccount(): void
    {
        $this->withBrowserFixture(static function (PDO $db, callable $request, callable $login, callable $verify, StarterAccountService $accounts): void {
            $path = '/account/delete';
            $member = $second = $foreign = $guest = '';
            $anonymous = ['_csrf' => self::csrf($request('/sign-in', $guest)), 'confirm' => 'delete', 'password' => self::PASSWORD];
            self::assertSame('/sign-in', $request($path, $guest, $anonymous)->getHeaderLine('Location'));
            self::assertSame('/account', $login($member)->getHeaderLine('Location'));
            self::assertSame('/account', $login($second)->getHeaderLine('Location'));
            self::assertSame('/account', $login($foreign, 'other@example.test')->getHeaderLine('Location'));
            $raw = $accounts->issue(AccountAction::ResetPassword, 1);
            $signed = $accounts->issueForEmail(AccountAction::ResetPassword, self::MEMBER);
            self::assertIsString($raw);
            self::assertIsString($signed);
            $accounts->issue(AccountAction::ResetPassword, 10);
            $db->exec("INSERT INTO auth_account_actions VALUES ('legacy-digest', 'verify_email', '1:0:old-email-digest', 1)");
            $db->exec("INSERT INTO auth_totp_enrollments VALUES ('member-pending', 1, 1, 'cipher', 1), ('foreign-pending', 10, 1, 'cipher', 1)");
            $db->exec("INSERT INTO auth_totp_recovery_codes VALUES (1, 'member-code'), (10, 'foreign-code')");
            $db->exec('CREATE TABLE custom_data (user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE RESTRICT)');
            $db->exec('INSERT INTO custom_data VALUES (1)');
            $csrf = self::csrf($request($path, $member));
            $proof = ['password' => self::PASSWORD, 'confirm' => 'delete', 'user_id' => 10];
            self::assertSame(419, $request($path, $member, $proof)->getStatusCode());
            $proof['_csrf'] = $csrf;
            self::assertSame(419, $request($path, $member, $proof, 'https://elsewhere.test')->getStatusCode());
            self::assertSame(422, $request($path, $member, ['confirm' => ''] + $proof)->getStatusCode());
            self::assertSame(422, $request($path, $member, ['password' => 'incorrect'] + $proof)->getStatusCode());
            self::assertSame(409, $request($path, $member, $proof)->getStatusCode());
            foreach (['users' => 2, 'auth_browser_sessions' => 3, 'auth_account_actions' => 4,
                'auth_totp_enrollments' => 2, 'auth_totp_recovery_codes' => 2, 'custom_data' => 1] as $table => $count) {
                self::assertSame($count, (int) DatabaseQuery::run($db, 'SELECT COUNT(*) FROM ' . $table)->fetchColumn(), $table);
            }
            self::assertSame(200, $request('/account', $second)->getStatusCode());
            $db->exec('DELETE FROM custom_data');
            $old = $member;
            self::assertSame('/sign-in', $request($path, $member, $proof)->getHeaderLine('Location'));
            self::assertNotSame($old, $member);
            $notice = $request('/sign-in', $member);
            self::assertStringContainsString('Your account was permanently deleted.', (string) $notice->getBody());
            self::assertNotSame($csrf, self::csrf($notice));
            self::assertSame('/sign-in', $request('/account', $old)->getHeaderLine('Location'));
            self::assertSame('/sign-in', $request('/account', $second)->getHeaderLine('Location'));
            self::assertSame(200, $request('/account', $foreign)->getStatusCode());
            self::assertSame(401, $login($member)->getStatusCode());
            self::assertFalse($accounts->resetPassword($raw, 'Rejected-fixture-password!'));
            self::assertFalse($accounts->resetPassword($signed, 'Rejected-fixture-password!'));
            foreach (['users', 'auth_browser_sessions', 'auth_account_actions', 'auth_totp_enrollments',
                'auth_totp_recovery_codes'] as $table) {
                self::assertSame(1, (int) DatabaseQuery::run($db, 'SELECT COUNT(*) FROM ' . $table)->fetchColumn(), $table);
            }
            self::assertSame(10, (int) DatabaseQuery::run($db, 'SELECT id FROM users')->fetchColumn());
            self::assertNull($accounts->issue(AccountAction::ResetPassword, 1));
        });
    }

    public function testDeletionRequiresFreshAuthenticatorProofAndIsRateLimited(): void
    {
        $this->withBrowserFixture(static function (PDO $db, callable $request, callable $login, callable $verify, StarterAccountService $accounts, TotpProvider $totp, Encrypter $encrypter): void {
            $secret = $totp->generateSecret();
            $db->prepare('UPDATE users SET two_factor_secret = ? WHERE id = 1')
                ->execute(['enc:v1:' . $encrypter->encryptString($secret)]);
            $generate = new \ReflectionMethod($totp, 'generateCode');
            $step = intdiv(time(), 30);
            $used = $generate->invoke($totp, $secret, $step);
            $cookie = $other = '';
            self::assertSame('/sign-in/two-factor', $login($cookie)->getHeaderLine('Location'));
            self::assertSame(0, (int) DatabaseQuery::run($db, 'SELECT COUNT(*) FROM auth_browser_sessions')->fetchColumn());
            self::assertSame('/account', $verify($cookie, $used)->getHeaderLine('Location'));
            $path = '/account/delete';
            $form = $request($path, $cookie);
            self::assertStringContainsString('not a recovery code', (string) $form->getBody());
            $proof = ['_csrf' => self::csrf($form), 'password' => self::PASSWORD, 'confirm' => 'delete'];
            foreach (['', str_repeat('a', 32), $used] as $code) {
                self::assertSame(422, $request($path, $cookie, ['code' => $code] + $proof)->getStatusCode());
            }
            $fresh = $generate->invoke($totp, $secret, $step + 1);
            self::assertSame('/sign-in', $request($path, $cookie, ['code' => $fresh] + $proof)->getHeaderLine('Location'));
            self::assertSame(0, (int) DatabaseQuery::run($db, 'SELECT COUNT(*) FROM users WHERE id = 1')->fetchColumn());

            self::assertSame('/account', $login($other, 'other@example.test')->getHeaderLine('Location'));
            $attempt = ['_csrf' => self::csrf($request($path, $other)), 'password' => 'incorrect', 'confirm' => 'delete'];
            for ($i = 0; $i < 5; ++$i) {
                self::assertSame(422, $request($path, $other, $attempt)->getStatusCode());
            }
            self::assertSame(429, $request($path, $other, ['password' => self::PASSWORD] + $attempt)->getStatusCode());
            self::assertSame(10, (int) DatabaseQuery::run($db, 'SELECT id FROM users')->fetchColumn());
        });
    }

    private static function csrf(ResponseInterface $response): string
    {
        self::assertSame(200, $response->getStatusCode());
        self::assertSame(1, preg_match('/name="_csrf" value="([a-f0-9]+)"/', (string) $response->getBody(), $match));
        return $match[1] ?? self::fail('Expected a CSRF token in the form.');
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
