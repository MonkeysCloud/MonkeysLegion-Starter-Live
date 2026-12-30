<?php

declare(strict_types=1);

namespace App\Controller;

use App\Controller\Api\AccountActionController;
use MonkeysLegion\Http\Message\Response;
use MonkeysLegion\Router\Attributes\Route;
use MonkeysLegion\Session\Contracts\SessionInterface;
use MonkeysLegion\Template\Renderer;
use Psr\Http\Message\ServerRequestInterface;

final readonly class BrowserPasswordResetController
{
    private const string LINK_REQUESTED = 'starter.browser_password_reset_requested';
    public const string PASSWORD_UPDATED = 'starter.browser_password_updated';

    public function __construct(
        private AccountActionController $actions,
        private Renderer $renderer,
    ) {
    }

    #[Route('GET', '/forgot-password', name: 'browser.forgot-password')]
    public function forgotForm(ServerRequestInterface $request): Response
    {
        return $this->view($this->session($request), reset: false);
    }

    #[Route('POST', '/forgot-password', name: 'browser.forgot-password.submit')]
    public function sendLink(ServerRequestInterface $request): Response
    {
        $session = $this->session($request);
        if ($session === null) {
            return self::unavailable();
        }

        // The browser route has already passed global CSRF middleware. Reuse the API's
        // address-independent response, async delivery and rate limits without an HTTP hop.
        $status = $this->actions->requestPassword($request)->getStatusCode();
        if ($status !== 202) {
            return $this->failure($session, reset: false, status: $status);
        }

        $session->flash(self::LINK_REQUESTED, true);
        return self::redirect('/forgot-password');
    }

    #[Route('GET', '/reset-password', name: 'browser.reset-password')]
    public function resetForm(ServerRequestInterface $request): Response
    {
        return $this->view($this->session($request), reset: true, nonce: $request->getAttribute('csp_nonce', ''));
    }

    #[Route('POST', '/reset-password', name: 'browser.reset-password.submit')]
    public function resetPassword(ServerRequestInterface $request): Response
    {
        $session = $this->session($request);
        if ($session === null) {
            return self::unavailable();
        }

        $status = $this->actions->confirmPassword($request)->getStatusCode();
        if ($status !== 200) {
            return $this->failure($session, reset: true, status: $status);
        }

        $session->regenerateToken();
        $session->flash(self::PASSWORD_UPDATED, true);
        return self::redirect('/sign-in');
    }

    private function failure(SessionInterface $session, bool $reset, int $status): Response
    {
        return match ($status) {
            422 => $this->view($session, $reset, 'Invalid or expired link, or invalid password. Reopen the email link to try again.', 422),
            429 => $this->view($session, $reset, 'Too many requests. Try again later.', 429),
            default => $this->view($session, $reset, 'Password reset is temporarily unavailable.', 503),
        };
    }

    private function session(ServerRequestInterface $request): ?SessionInterface
    {
        $session = $request->getAttribute('session');
        return $session instanceof SessionInterface && $session->isStarted ? $session : null;
    }

    private function view(?SessionInterface $session, bool $reset, string $error = '', int $status = 200, mixed $nonce = ''): Response
    {
        if ($session === null) {
            return self::unavailable();
        }

        return Response::html($this->renderer->render('auth.password-reset', [
            'reset' => $reset,
            'csrf' => $session->token(),
            'error' => $error,
            'linkRequested' => !$reset && $error === '' && $session->getFlash(self::LINK_REQUESTED) === true,
            'nonce' => is_string($nonce) ? $nonce : '',
        ]), $status)->withHeader('Cache-Control', 'private, no-store');
    }

    private static function redirect(string $path): Response
    {
        return Response::redirect($path, 303)->withHeader('Cache-Control', 'private, no-store');
    }

    private static function unavailable(): Response
    {
        return Response::html('Password reset requires a browser session.', 503)
            ->withHeader('Cache-Control', 'private, no-store');
    }
}
