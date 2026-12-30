<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\User;
use MonkeysLegion\Auth\Guard\AuthManager;
use MonkeysLegion\Auth\Guard\SessionGuard;
use MonkeysLegion\Session\Contracts\SessionInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Use this check on every protected starter browser route, not the bare session guard.
 *
 * @phpstan-import-type LockedUserRow from AccountTransaction
 */
final readonly class BrowserIdentity
{
    public function __construct(private AuthManager $guards, private BrowserSessions $sessions)
    {
    }

    public function authenticate(ServerRequestInterface $request, SessionInterface $session): ?User
    {
        $guard = $this->guard();
        $guard->reset();
        // Never accept remember-me, JWT, or a cached guard identity here.
        $user = $guard->authenticate($request->withCookieParams([]));
        if (!$user instanceof User) {
            return null;
        }
        if (!$this->sessions->active($session, $user)) {
            $this->clear($session);
            return null;
        }
        return $user;
    }

    /** @param (\Closure(\PDO, LockedUserRow): bool)|null $check */
    public function login(ServerRequestInterface $request, SessionInterface $session, User $user, ?\Closure $check = null): bool
    {
        $this->sessions->close($session);
        $this->guard()->login($user);
        try {
            if ($this->sessions->open($session, $user, $request->getHeaderLine('User-Agent'), $check)) {
                return true;
            }
        } catch (\Throwable $error) {
            $this->clear($session);
            throw $error;
        }
        $this->clear($session);
        return false;
    }

    public function logout(SessionInterface $session): void
    {
        $this->sessions->close($session);
        $this->clear($session);
    }

    public function clear(SessionInterface $session): void
    {
        $this->guard()->reset();
        $session->invalidate();
        $session->regenerateToken();
    }

    private function guard(): SessionGuard
    {
        $guard = $this->guards->guard('session');
        if (!$guard instanceof SessionGuard) {
            throw new \LogicException('Browser authentication requires the session guard.');
        }
        return $guard;
    }
}
