<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Controller\Api\AccountActionController;
use App\Controller\BrowserPasswordResetController;
use App\Job\SendAccountActionJob;
use App\Service\StarterAccountService;
use Laminas\Diactoros\ServerRequest;
use MonkeysLegion\Auth\Contract\RateLimiterInterface;
use MonkeysLegion\Auth\Service\AccountAction;
use MonkeysLegion\Auth\Service\PasswordHasher;
use MonkeysLegion\Database\Contracts\ConnectionInterface;
use MonkeysLegion\Http\Middleware\SessionCsrfMiddleware;
use MonkeysLegion\Mail\Message;
use MonkeysLegion\Mail\TransportInterface;
use MonkeysLegion\Mlc\Config;
use MonkeysLegion\Queue\Contracts\QueueDispatcherInterface;
use MonkeysLegion\Session\Drivers\FileDriver;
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

final class BrowserPasswordResetTest extends TestCase
{
    public function testFormsProtectBothPostsAndUseThePrivateDeliveryAndSingleUseResetFlow(): void
    {
        if (!class_exists(AccountAction::class) || !class_exists(SessionCsrfMiddleware::class)
            || !in_array('sqlite', PDO::getAvailableDrivers(), true)) {
            self::markTestSkipped('Requires the local Auth and HTTP candidates and PDO SQLite.');
        }

        $db = new PDO('sqlite::memory:');
        $db->exec('CREATE TABLE auth_account_actions (digest TEXT PRIMARY KEY, purpose TEXT, subject TEXT, expires_at INT)');
        $db->exec('CREATE TABLE users (id INTEGER PRIMARY KEY, email TEXT, token_version INT, email_verified_at TEXT, password_hash TEXT, remember_token TEXT, updated_at TEXT)');
        $db->exec("INSERT INTO users (id, email, token_version, password_hash) VALUES (1, 'member@example.test', 1, 'original-hash')");
        $connection = $this->createStub(ConnectionInterface::class);
        $connection->method('pdo')->willReturn($db);
        $accounts = new StarterAccountService($connection, new PasswordHasher(algorithm: PASSWORD_BCRYPT, bcryptCost: 4));
        $jobs = [];
        $queue = $this->createMock(QueueDispatcherInterface::class);
        $queue->expects(self::exactly(2))->method('dispatch')->willReturnCallback(static function (SendAccountActionJob $job) use (&$jobs): void {
            $jobs[] = $job;
        });
        $limiter = $this->createStub(RateLimiterInterface::class);
        $limiter->method('attempt')->willReturn(true);
        $config = new Config(['queue' => ['default' => 'database'], 'mail' => ['driver' => 'smtp', 'from' => ['address' => 'help@example.test']]]);
        $actions = new AccountActionController($accounts, $queue, $limiter, $config);

        $dir = sys_get_temp_dir() . '/ml-live-password-reset-' . bin2hex(random_bytes(8));
        self::assertTrue(mkdir($dir, 0700));
        try {
            $session = new SessionManager(new FileDriver($dir));
            $session->start();
            $csrf = $session->token();
            $parser = new Parser();
            $renderer = new Renderer($parser, new Compiler($parser), new Loader(dirname(__DIR__, 2) . '/resources/views', $dir), false, $dir);
            $controller = new BrowserPasswordResetController($actions, $renderer);
            $middleware = new SessionCsrfMiddleware(sessionToken: static fn (): string => $session->token(), origin: 'https://example.test');
            $request = new ServerRequest()->withAttribute('session', $session);
            $forgotForm = $controller->forgotForm($request);
            self::assertSame('private, no-store', $forgotForm->getHeaderLine('Cache-Control'));
            $forgotHtml = (string) $forgotForm->getBody();
            self::assertStringContainsString('action="/forgot-password"', $forgotHtml);
            self::assertStringContainsString('name="_csrf" value="' . $csrf . '"', $forgotHtml);
            self::assertStringContainsString('Send reset code', $forgotHtml);

            $post = $request->withMethod('POST')->withHeader('Origin', 'https://example.test');
            $send = self::handler($controller->sendCode(...));
            self::assertSame(419, $middleware->process($post->withParsedBody(['email' => 'member@example.test']), $send)->getStatusCode());
            $notices = [];
            foreach (['member@example.test', 'unknown@example.test'] as $email) {
                $response = $middleware->process($post->withParsedBody(['email' => $email, '_csrf' => $csrf]), $send);
                self::assertSame(303, $response->getStatusCode());
                self::assertSame('/reset-password', $response->getHeaderLine('Location'));
                $notices[] = (string) $controller->resetForm($request)->getBody();
            }
            self::assertSame($notices[0], $notices[1]);
            self::assertStringContainsString('If the account is eligible, a code will be sent.', $notices[0]);
            self::assertStringContainsString('action="/reset-password"', $notices[0]);
            self::assertStringContainsString('name="_csrf" value="' . $csrf . '"', $notices[0]);
            self::assertStringContainsString('Reset code', $notices[0]);
            self::assertStringContainsString('New password', $notices[0]);
            self::assertSame(0, (int) $db->query('SELECT COUNT(*) FROM auth_account_actions')->fetchColumn());

            $token = null;
            $mail = $this->createMock(TransportInterface::class);
            $mail->expects(self::once())->method('send')->willReturnCallback(static function (Message $message) use (&$token): void {
                self::assertSame('member@example.test', $message->getTo());
                self::assertSame(1, preg_match('/\b[a-f0-9]{64}\b/', $message->getContent(), $match));
                $token = $match[0];
            });
            foreach ($jobs as $job) {
                $job->deliver($accounts, $mail, $config);
            }
            self::assertIsString($token);
            $reset = self::handler($controller->resetPassword(...));
            $password = 'New-fixture-password!';
            $body = ['token' => $token, 'password' => $password];
            self::assertSame(419, $middleware->process($post->withParsedBody($body), $reset)->getStatusCode());
            self::assertSame('original-hash', $db->query('SELECT password_hash FROM users')->fetchColumn());

            $response = $middleware->process($post->withParsedBody($body + ['_csrf' => $csrf]), $reset);
            self::assertSame(303, $response->getStatusCode());
            self::assertSame('/sign-in', $response->getHeaderLine('Location'));
            self::assertNotSame($csrf, $session->token());
            self::assertTrue(password_verify($password, (string) $db->query('SELECT password_hash FROM users')->fetchColumn()));
            $replay = $middleware->process($post->withParsedBody($body + ['_csrf' => $session->token()]), $reset);
            self::assertSame(422, $replay->getStatusCode());
            self::assertStringNotContainsString($token, (string) $replay->getBody());
            self::assertStringNotContainsString($password, (string) $replay->getBody());
        } finally {
            foreach (new \FilesystemIterator($dir) as $file) {
                unlink($file->getPathname());
            }
            rmdir($dir);
        }
    }

    private static function handler(\Closure $action): RequestHandlerInterface
    {
        return new readonly class ($action) implements RequestHandlerInterface {
            public function __construct(private \Closure $action) {}

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return ($this->action)($request);
            }
        };
    }
}
