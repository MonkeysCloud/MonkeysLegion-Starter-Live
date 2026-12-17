<?php

declare(strict_types=1);

namespace App\Controller;

use MonkeysLegion\Auth\DTO\AuthResult;
use MonkeysLegion\Auth\Exception\AuthException;
use MonkeysLegion\Auth\Guard\AuthManager;
use MonkeysLegion\Auth\Guard\SessionGuard;
use MonkeysLegion\Auth\Service\AuthService;
use MonkeysLegion\Auth\Service\JwtService;
use MonkeysLegion\Http\Message\Response;
use MonkeysLegion\Router\Attributes\Route;
use MonkeysLegion\Router\Attributes\Throttle;
use MonkeysLegion\Session\Contracts\SessionInterface;
use MonkeysLegion\Template\Renderer;
use Psr\Http\Message\ServerRequestInterface;

final readonly class BrowserSessionController
{
    private const string CHALLENGE = 'starter.browser_2fa';

    public function __construct(private AuthService $auth, private AuthManager $guards, private Renderer $renderer) {}

    #[Route('GET', '/sign-in', name: 'browser.sign-in')]
    public function form(ServerRequestInterface $request): Response
    {
        $session = $this->session($request);
        return $session === null ? self::unavailable() : $this->view($session, 'sign-in');
    }

    #[Route('POST', '/sign-in', name: 'browser.sign-in.submit')]
    #[Throttle(max: 5, per: 60)]
    public function login(ServerRequestInterface $request): Response
    {
        $session = $this->session($request);
        if ($session === null) {
            return self::unavailable();
        }
        $body = $request->getParsedBody();
        $email = is_array($body) ? ($body['email'] ?? null) : null;
        $password = is_array($body) ? ($body['password'] ?? null) : null;
        $session->forget(self::CHALLENGE);
        if (!is_string($email) || strlen($email) > 254 || !filter_var(trim($email), FILTER_VALIDATE_EMAIL)
            || !is_string($password) || $password === '' || strlen($password) > 72) {
            return $this->view($session, 'sign-in', 'Invalid credentials.', 422);
        }
        $ip = $request->getAttribute('client_ip', $request->getServerParams()['REMOTE_ADDR'] ?? null);
        try {
            $result = $this->auth->login(strtolower(trim($email)), $password,
                is_string($ip) && filter_var($ip, FILTER_VALIDATE_IP) ? $ip : null);
        } catch (AuthException) {
            return $this->view($session, 'sign-in', 'Sign-in was not accepted.', 401);
        }
        if ($result->requires2FA && $result->challengeToken !== null) {
            $session->set(self::CHALLENGE, $result->challengeToken);
            return self::redirect('/sign-in/two-factor');
        }
        return $this->complete($session, $result);
    }

    #[Route('GET', '/sign-in/two-factor', name: 'browser.two-factor')]
    public function challenge(ServerRequestInterface $request): Response
    {
        $session = $this->session($request);
        return $session !== null && $session->has(self::CHALLENGE) ? $this->view($session, 'two-factor') : self::redirect('/sign-in');
    }

    #[Route('POST', '/sign-in/two-factor', name: 'browser.two-factor.submit')]
    #[Throttle(max: 5, per: 60)]
    public function verify(ServerRequestInterface $request): Response
    {
        $session = $this->session($request);
        $challenge = $session?->get(self::CHALLENGE);
        if ($session === null || !is_string($challenge)) {
            return self::redirect('/sign-in');
        }
        $body = $request->getParsedBody();
        $code = is_array($body) ? ($body['code'] ?? null) : null;
        if (!is_string($code) || strlen($code) > 128 || trim($code) === '') {
            return $this->view($session, 'two-factor', 'Enter an authenticator code.', 422);
        }
        try {
            return $this->complete($session, $this->auth->verify2FA($challenge, $code));
        } catch (AuthException) {
            return $this->view($session, 'two-factor', 'The code was not accepted. Restart sign-in if it expired.', 401);
        }
    }

    #[Route('GET', '/account', name: 'browser.account')]
    public function account(ServerRequestInterface $request): Response
    {
        $session = $this->session($request);
        if ($session === null) {
            return self::unavailable();
        }
        // This starter does not issue or accept remember-me browser credentials.
        $user = $this->guard()->authenticate($request->withCookieParams([]));
        return $user === null ? self::redirect('/sign-in') : $this->view($session, 'account');
    }

    #[Route('POST', '/sign-out', name: 'browser.sign-out')]
    public function logout(ServerRequestInterface $request): Response
    {
        $session = $this->session($request);
        if ($session === null) {
            return self::unavailable();
        }
        $this->guard()->logout();
        $session->forget(self::CHALLENGE);
        $session->regenerateToken();
        return self::redirect('/sign-in');
    }

    private function complete(SessionInterface $session, AuthResult $result): Response
    {
        if (!$result->success || $result->user === null) {
            return $this->view($session, 'sign-in', 'Sign-in was not accepted.', 401);
        }
        $this->guard()->login($result->user);
        $session->forget(self::CHALLENGE);
        $session->regenerateToken();
        return self::redirect('/account');
    }

    private function session(ServerRequestInterface $request): ?SessionInterface
    {
        $session = $request->getAttribute('session');
        return defined(JwtService::class . '::TYPE_ACCESS') && $session instanceof SessionInterface && $session->isStarted
            ? $session : null;
    }

    private function guard(): SessionGuard
    {
        $guard = $this->guards->guard('session');
        if (!$guard instanceof SessionGuard) {
            throw new \LogicException('Browser authentication requires the session guard.');
        }
        return $guard;
    }

    private function view(SessionInterface $session, string $screen, string $error = '', int $status = 200): Response
    {
        return Response::html($this->renderer->render('auth.browser-session', [
            'screen' => $screen, 'csrf' => $session->token(), 'error' => $error,
            'passwordUpdated' => $screen === 'sign-in' && $error === ''
                && $session->getFlash(BrowserPasswordResetController::PASSWORD_UPDATED) === true,
        ]), $status)->withHeader('Cache-Control', 'private, no-store');
    }

    private static function redirect(string $path): Response
    {
        return Response::redirect($path, 303)->withHeader('Cache-Control', 'private, no-store');
    }

    private static function unavailable(): Response
    {
        return Response::html('Browser sign-in requires the compatible Auth candidate and sessions.', 503)
            ->withHeader('Cache-Control', 'no-store');
    }
}
