<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Service\AccountDeletion;
use App\Service\BrowserIdentity;
use App\Service\BrowserSessions;
use MonkeysLegion\Auth\Contract\RateLimiterInterface;
use MonkeysLegion\Http\Message\Response;
use MonkeysLegion\Router\Attributes\Route;
use MonkeysLegion\Session\Contracts\SessionInterface;
use MonkeysLegion\Template\Renderer;
use PDOException;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;

final readonly class BrowserAccountController
{
    public function __construct(
        private BrowserIdentity $identity,
        private BrowserSessions $sessions,
        private AccountDeletion $deletion,
        private RateLimiterInterface $limiter,
        private Renderer $renderer,
        private LoggerInterface $logger,
    ) {
    }

    #[Route('GET', '/account/sessions', name: 'browser.sessions')]
    public function sessions(ServerRequestInterface $request): Response
    {
        return $this->handle($request, 'sessions');
    }

    #[Route('POST', '/account/sessions/revoke', name: 'browser.sessions.revoke')]
    public function revoke(ServerRequestInterface $request): Response
    {
        return $this->handle($request, 'revoke');
    }

    #[Route('GET', '/account/delete', name: 'browser.delete.form')]
    public function deleteForm(ServerRequestInterface $request): Response
    {
        return $this->handle($request, 'delete-form');
    }

    #[Route('POST', '/account/delete', name: 'browser.delete.submit')]
    public function delete(ServerRequestInterface $request): Response
    {
        return $this->handle($request, 'delete');
    }

    // The global session CSRF middleware guards both POST routes before dispatch.
    private function handle(ServerRequestInterface $request, string $operation): Response
    {
        $session = $request->getAttribute('session');
        if (!$session instanceof SessionInterface || !$session->isStarted) {
            return self::privateResponse(Response::html('Browser account settings require a session.', 503));
        }
        $user = $this->identity->authenticate($request, $session);
        if ($user === null || !$user->isVerified) {
            return self::redirect($user === null ? '/sign-in' : '/verify-email');
        }
        $body = $request->getParsedBody();
        $body = is_array($body) ? $body : [];
        if ($operation === 'sessions') {
            return $this->view($session, $user, 'sessions');
        }
        if ($operation === 'revoke') {
            $id = $body['device'] ?? null;
            return is_string($id) && $this->sessions->revoke($session, $user, $id)
                ? self::redirect('/account/sessions')
                : $this->view($session, $user, 'sessions', 'That browser session is not available to sign out.', 404);
        }
        if ($operation === 'delete-form') {
            return $this->view($session, $user, 'delete');
        }
        if (!$this->limiter->attempt('browser-delete-account:' . $user->id, 5, 600)) {
            return $this->view($session, $user, 'delete', 'Too many attempts. Try again later.', 429);
        }
        $password = $body['password'] ?? null;
        $input = $body['code'] ?? null;
        $code = is_string($input) && strlen($input) <= 16 ? trim($input) : '';
        try {
            $deleted = ($body['confirm'] ?? null) === 'delete' && is_string($password)
                && $this->deletion->delete($user, $session, $password, $code);
        } catch (PDOException $error) {
            // Log no query, form input or credentials; PDO messages can contain data.
            $this->logger->warning('Browser account deletion could not be committed.', ['sqlstate' => $error->getCode()]);
            return $this->view($session, $user, 'delete', 'The account could not be deleted. Try again or contact support.', 409);
        }
        if (!$deleted) {
            return $this->view($session, $user, 'delete', 'Deletion was not accepted. Check your credentials and confirmation.', 422);
        }
        $this->identity->clear($session);
        $session->flash('starter.account_deleted', true);
        return self::redirect('/sign-in');
    }

    private function view(SessionInterface $session, User $user, string $screen, string $error = '', int $status = 200): Response
    {
        return self::privateResponse(Response::html($this->renderer->render('auth.browser-account', [
            'csrf' => $session->token(), 'screen' => $screen, 'error' => $error,
            'devices' => $screen === 'sessions' ? $this->sessions->list($session, $user) : [],
            'requiresTotp' => $user->hasTwoFactorEnabled(),
        ]), $status));
    }

    private static function redirect(string $path): Response
    {
        return self::privateResponse(Response::redirect($path, 303));
    }

    private static function privateResponse(Response $response): Response
    {
        return $response->withHeader('Cache-Control', 'private, no-store')->withHeader('Referrer-Policy', 'no-referrer');
    }
}
