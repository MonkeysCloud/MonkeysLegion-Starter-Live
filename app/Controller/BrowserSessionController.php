<?php

declare(strict_types=1);

namespace App\Controller;

use App\Controller\Api\AccountActionController;
use App\Entity\User;
use MonkeysLegion\Auth\DTO\AuthResult;
use MonkeysLegion\Auth\Exception\AuthException;
use MonkeysLegion\Auth\Exception\RateLimitExceededException;
use MonkeysLegion\Auth\Exception\UserAlreadyExistsException;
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
    public const string CHALLENGE = 'starter.browser_2fa';
    private const string EMAIL_NOTICE = 'If the account is eligible, a verification code will be sent.';

    public function __construct(
        private AuthService $auth,
        private AuthManager $guards,
        private Renderer $renderer,
        private ?AccountActionController $actions = null,
    ) {}

    #[Route('GET', '/sign-in', name: 'browser.sign-in')]
    public function form(ServerRequestInterface $request): Response
    {
        $session = $this->session($request);
        return $session === null ? self::unavailable() : $this->view($session, 'sign-in',
            notice: $session->pull('starter.email_verified') === true ? 'Email verified. You can now sign in.' : '');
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
        $session->forget(BrowserTotpController::SETUP);
        if (!is_string($email) || strlen($email) > 254 || !filter_var(trim($email), FILTER_VALIDATE_EMAIL)
            || !is_string($password) || $password === '' || strlen($password) > 72 || str_contains($password, "\0")) {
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
        if (!is_string($code) || strlen($code) > 128 || preg_match('/\A(?:[0-9]{6}|[a-f0-9]{32})\z/i', trim($code)) !== 1) {
            return $this->view($session, 'two-factor', 'Enter an authenticator or recovery code.', 422);
        }
        try {
            return $this->complete($session, $this->auth->verify2FA($challenge, trim($code)));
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
        if (!$user instanceof User) {
            return self::redirect('/sign-in');
        }
        return !$user->isVerified ? self::redirect('/verify-email') : $this->view($session, 'account');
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
        $session->forget(BrowserTotpController::SETUP);
        $session->regenerateToken();
        return self::redirect('/sign-in');
    }

    #[Route('GET', '/sign-up', name: 'browser.sign-up')]
    public function signUpForm(ServerRequestInterface $request): Response
    {
        $session = $this->session($request);
        return $session === null ? self::unavailable() : $this->view($session, 'sign-up');
    }

    #[Route('POST', '/sign-up', name: 'browser.sign-up.submit')]
    public function signUp(ServerRequestInterface $request): Response
    {
        $session = $this->session($request);
        if ($session === null) {
            return self::unavailable();
        }
        if (!$this->actions?->canDeliver()) {
            return $this->view($session, 'sign-up', 'Sign-up is temporarily unavailable.', 503);
        }

        $body = (array) $request->getParsedBody();
        $name = is_string($body['name'] ?? null) ? trim($body['name']) : '';
        $email = is_string($body['email'] ?? null) ? strtolower(trim($body['email'])) : '';
        $password = $body['password'] ?? null;
        if (!mb_check_encoding($name, 'UTF-8') || mb_strlen($name) < 2 || mb_strlen($name) > 100
            || strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL)
            || !is_string($password) || !mb_check_encoding($password, 'UTF-8') || str_contains($password, "\0")
            || mb_strlen($password) < 8 || strlen($password) > 72
            || $password !== ($body['password_confirmation'] ?? null)) {
            return $this->view($session, 'sign-up', 'Check your name, email, and matching passwords.', 422);
        }

        $ip = $request->getAttribute('client_ip', $request->getServerParams()['REMOTE_ADDR'] ?? null);
        try {
            $this->auth->register($email, $password, ['name' => $name],
                is_string($ip) && filter_var($ip, FILTER_VALIDATE_IP) ? $ip : null);
        } catch (UserAlreadyExistsException) {
            // Do not replace the account or send mail on a duplicate signup.
            return $this->verificationRequested($session);
        } catch (RateLimitExceededException) {
            return $this->view($session, 'sign-up', 'Too many requests. Try again later.', 429);
        } catch (\InvalidArgumentException) {
            return $this->view($session, 'sign-up', 'Choose a password that meets the password policy.', 422);
        }

        // Use the same throttled delivery path as a standalone resend. Neither path signs the user in.
        return $this->sendVerification($request, $session, $email);
    }

    #[Route('GET', '/verify-email', name: 'browser.verify-email')]
    public function verificationForm(ServerRequestInterface $request): Response
    {
        $session = $this->session($request);
        return $session === null ? self::unavailable() : $this->view($session, 'verify-email',
            notice: $session->pull('starter.email_notice') === true ? self::EMAIL_NOTICE : '');
    }

    #[Route('POST', '/verify-email/request', name: 'browser.verify-email.request')]
    public function requestVerification(ServerRequestInterface $request): Response
    {
        $session = $this->session($request);
        if ($session === null) {
            return self::unavailable();
        }
        $email = ((array) $request->getParsedBody())['email'] ?? null;
        return $this->sendVerification($request, $session, $email);
    }

    #[Route('POST', '/verify-email', name: 'browser.verify-email.submit')]
    public function confirmVerification(ServerRequestInterface $request): Response
    {
        $session = $this->session($request);
        if ($session === null) {
            return self::unavailable();
        }
        $status = $this->actions?->confirmEmail($request)->getStatusCode();
        if ($status === 200) {
            $session->set('starter.email_verified', true);
            return self::redirect('/sign-in');
        }
        return match ($status) {
            422 => $this->view($session, 'verify-email', 'Invalid or expired code.', 422),
            429 => $this->view($session, 'verify-email', 'Too many requests. Try again later.', 429),
            default => $this->view($session, 'verify-email', 'Email verification is temporarily unavailable.', 503),
        };
    }

    private function sendVerification(ServerRequestInterface $request, SessionInterface $session, mixed $email): Response
    {
        $status = $this->actions?->requestEmail($request->withParsedBody(['email' => $email]))->getStatusCode();
        return match ($status) {
            202 => $this->verificationRequested($session),
            429 => $this->view($session, 'verify-email', 'Too many requests. Try again later.', 429),
            default => $this->view($session, 'verify-email', 'Email delivery is temporarily unavailable.', 503),
        };
    }

    private function verificationRequested(SessionInterface $session): Response
    {
        $session->set('starter.email_notice', true);
        return self::redirect('/verify-email');
    }

    private function complete(SessionInterface $session, AuthResult $result): Response
    {
        if (!$result->success || $result->user === null) {
            return $this->view($session, 'sign-in', 'Sign-in was not accepted.', 401);
        }
        if (!$result->user instanceof User || !$result->user->isVerified) {
            $session->forget(self::CHALLENGE);
            return self::redirect('/verify-email');
        }
        $this->guard()->login($result->user);
        $session->forget(self::CHALLENGE);
        $session->forget(BrowserTotpController::SETUP);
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

    private function view(SessionInterface $session, string $screen, string $error = '', int $status = 200, string $notice = ''): Response
    {
        return Response::html($this->renderer->render('auth.browser-session', [
            'screen' => $screen, 'csrf' => $session->token(), 'error' => $error, 'notice' => $notice,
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
