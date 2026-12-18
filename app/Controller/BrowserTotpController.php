<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Service\TotpEnrollment;
use MonkeysLegion\Auth\Contract\ChallengeReplayStoreInterface;
use MonkeysLegion\Auth\Contract\RateLimiterInterface;
use MonkeysLegion\Auth\Contract\TotpReplayStoreInterface;
use MonkeysLegion\Auth\Guard\AuthManager;
use MonkeysLegion\Auth\Guard\SessionGuard;
use MonkeysLegion\Http\Message\Response;
use MonkeysLegion\Router\Attributes\Route;
use MonkeysLegion\Session\Contracts\SessionInterface;
use MonkeysLegion\Template\Renderer;
use Psr\Http\Message\ServerRequestInterface;

final readonly class BrowserTotpController
{
    public const string SETUP = 'starter.browser_totp_setup';

    public function __construct(
        private AuthManager $guards,
        private TotpEnrollment $enrollment,
        private RateLimiterInterface $limiter,
        private ChallengeReplayStoreInterface $replay,
        private Renderer $renderer,
    ) {
    }

    #[Route('GET', '/account/two-factor', name: 'browser.totp')]
    public function form(ServerRequestInterface $request): Response
    {
        return $this->handle($request, 'form');
    }

    #[Route('POST', '/account/two-factor/begin', name: 'browser.totp.begin')]
    public function begin(ServerRequestInterface $request): Response
    {
        return $this->handle($request, 'begin');
    }

    #[Route('POST', '/account/two-factor/confirm', name: 'browser.totp.confirm')]
    public function confirm(ServerRequestInterface $request): Response
    {
        return $this->handle($request, 'confirm');
    }

    #[Route('POST', '/account/two-factor/recovery-codes', name: 'browser.totp.recovery')]
    public function regenerate(ServerRequestInterface $request): Response
    {
        return $this->handle($request, 'regenerate');
    }

    #[Route('POST', '/account/two-factor/disable', name: 'browser.totp.disable')]
    public function disable(ServerRequestInterface $request): Response
    {
        return $this->handle($request, 'disable');
    }

    private function handle(ServerRequestInterface $request, string $operation): Response
    {
        $session = $request->getAttribute('session');
        $guard = $this->guards->has('session') ? $this->guards->guard('session') : null;
        if (
            !$session instanceof SessionInterface || !$session->isStarted || !$guard instanceof SessionGuard
            || !$this->replay instanceof TotpReplayStoreInterface
        ) {
            return self::privateResponse(Response::html('Authenticator settings are temporarily unavailable.', 503));
        }
        // Require the actual, current browser session, not a cached guard user or remember-me cookie.
        $guard->reset();
        $user = $guard->authenticate($request->withCookieParams([]));
        if (!$user instanceof User) {
            $session->forget(self::SETUP);
            return self::privateResponse(Response::redirect('/sign-in', 303));
        }
        if (!$user->isVerified) {
            $session->forget(self::SETUP);
            return self::privateResponse(Response::redirect('/verify-email', 303));
        }
        $screen = $user->hasTwoFactorEnabled() ? 'enabled' : 'disabled';
        if ($operation === 'form') {
            return $this->view($session, $screen);
        }
        if (!$this->limiter->attempt('browser-totp-enroll:' . $user->id, 10, 600)) {
            return $this->view($session, $screen, 'Too many requests. Try again later.', 429);
        }

        $body = (array) $request->getParsedBody();
        $password = $body['password'] ?? null;
        $input = $body['code'] ?? null;
        $code = is_string($input) && strlen($input) <= 16 ? trim($input) : '';
        $codes = null;
        switch ($operation) {
            case 'begin':
                $session->forget(self::SETUP);
                $setup = is_string($password)
                    ? $this->enrollment->begin($user->id, $user->token_version, $password) : null;
                if ($setup !== null) {
                    $session->set(self::SETUP, $setup['setup_token']);
                    return $this->view($session, 'setup', secret: $setup['secret'], uri: $setup['provisioning_uri']);
                }
                break;
            case 'confirm':
                $token = $session->get(self::SETUP);
                if (!$user->hasTwoFactorEnabled() && is_string($token)) {
                    $codes = $this->enrollment->confirm($user->id, $user->token_version, $token, $code, $this->replay);
                    $screen = 'setup';
                }
                break;
            case 'regenerate':
            case 'disable':
                if (is_string($password)) {
                    $codes = $this->enrollment->manage(
                        $user->id,
                        $user->token_version,
                        $password,
                        $code,
                        $operation === 'disable',
                        $this->replay,
                    );
                }
                break;
        }
        if ($codes === null) {
            return $this->view(
                $session,
                $screen,
                'The action was not accepted. Check your credentials or start setup again.',
                422,
            );
        }

        // All sessions have been revoked by the version bump. Do not upgrade this session
        // or store recovery codes in it; deliver the codes in this response only.
        $guard->reset(); // The transaction already cleared the persistent remember token.
        $guard->logout();
        $session->forget(self::SETUP);
        $session->forget(BrowserSessionController::CHALLENGE);
        $session->regenerateToken();
        return $this->view($session, $codes === [] ? 'removed' : 'recovery', codes: $codes);
    }

    /** @param list<string> $codes */
    private function view(
        SessionInterface $session,
        string $screen,
        string $error = '',
        int $status = 200,
        string $secret = '',
        string $uri = '',
        array $codes = [],
    ): Response {
        return self::privateResponse(Response::html($this->renderer->render('auth.browser-totp', [
            'csrf' => $session->token(), 'screen' => $screen, 'error' => $error,
            'secret' => $secret, 'uri' => $uri, 'codes' => $codes,
        ]), $status));
    }

    private static function privateResponse(Response $response): Response
    {
        return $response->withHeader('Cache-Control', 'private, no-store')
            ->withHeader('Referrer-Policy', 'no-referrer');
    }
}
