<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\User;
use MonkeysLegion\Database\Contracts\ConnectionInterface;
use MonkeysLegion\Mlc\Config;
use MonkeysLegion\Session\Contracts\SessionInterface;
use PDO;

/**
 * Server-side browser authorization in addition to the starter's SessionGuard.
 *
 * @phpstan-import-type LockedUserRow from AccountTransaction
 */
final readonly class BrowserSessions
{
    public function __construct(private ConnectionInterface $connection, private Config $config)
    {
    }

    /** @param (\Closure(PDO, LockedUserRow): bool)|null $check */
    public function open(SessionInterface $session, User $user, string $agent, ?\Closure $check = null): bool
    {
        $agent = mb_scrub(substr($agent, 0, 255), 'UTF-8');
        $agent = trim(preg_replace('/[\p{C}\p{Z}]+/u', ' ', $agent) ?? '');
        return AccountTransaction::run($this->connection->pdo(), function (PDO $db) use ($session, $user, $agent, $check): bool {
            $row = AccountTransaction::lockUser($db, $user->id);
            if ($row === null || (int) $row['token_version'] !== $user->getTokenVersion()
                || $row['email_verified_at'] === null || ($check !== null && !$check($db, $row))) {
                return false;
            }
            $now = time();
            // No raw cookie/session identifier is stored or rendered. The form ID
            // is independent of the session digest and does not grant access.
            $db->prepare('INSERT INTO auth_browser_sessions'
                . ' (id, session_digest, user_id, token_version, user_agent, last_seen_at, expires_at)'
                . ' VALUES (?, ?, ?, ?, ?, ?, ?)')->execute([
                    bin2hex(random_bytes(16)), self::digest($session), $user->id, $user->getTokenVersion(),
                    $agent, $now, $now + $this->lifetime(),
                ]);
            return true;
        });
    }

    public function active(SessionInterface $session, User $user): bool
    {
        $now = time();
        $db = $this->connection->pdo();
        $where = ' WHERE session_digest = ? AND user_id = ? AND token_version = ? AND expires_at > ?';
        $params = [self::digest($session), $user->id, $user->getTokenVersion(), $now];
        $stmt = $db->prepare('SELECT last_seen_at FROM auth_browser_sessions' . $where);
        $stmt->execute($params);
        /** @var int|string|false $seen */
        $seen = $stmt->fetchColumn();
        $stmt->closeCursor();
        if ($seen === false) {
            return false;
        }
        if ((int) $seen !== $now) {
            $db->prepare('UPDATE auth_browser_sessions SET last_seen_at = ?, expires_at = ?' . $where
                . ' AND last_seen_at < ?')->execute([$now, $now + $this->lifetime(), ...$params, $now]);
        }
        return true;
    }

    /** @return list<array{id: string, user_agent: string, seen: string, current: bool}> */
    public function list(SessionInterface $session, User $user): array
    {
        $stmt = $this->connection->pdo()->prepare('SELECT id, session_digest, user_agent, last_seen_at'
            . ' FROM auth_browser_sessions WHERE user_id = ? AND token_version = ? AND expires_at > ?'
            . ' ORDER BY last_seen_at DESC, id');
        $stmt->execute([$user->id, $user->getTokenVersion(), time()]);
        $digest = self::digest($session);
        /** @var list<array{id: string, session_digest: string, user_agent: string, last_seen_at: int|string}> $rows */
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        return array_map(static fn (array $row): array => [
            'id' => $row['id'],
            'user_agent' => $row['user_agent'] !== '' ? $row['user_agent'] : 'Unknown browser',
            'seen' => gmdate('Y-m-d H:i:s', (int) $row['last_seen_at']) . ' UTC',
            'current' => hash_equals($digest, $row['session_digest']),
        ], $rows);
    }

    public function revoke(SessionInterface $session, User $user, string $id): bool
    {
        if (preg_match('/\A[a-f0-9]{32}\z/', $id) !== 1) {
            return false;
        }
        $stmt = $this->connection->pdo()->prepare('DELETE FROM auth_browser_sessions'
            . ' WHERE id = ? AND user_id = ? AND token_version = ? AND expires_at > ? AND session_digest <> ?');
        $stmt->execute([$id, $user->id, $user->getTokenVersion(), time(), self::digest($session)]);
        return $stmt->rowCount() === 1;
    }

    public function close(SessionInterface $session): void
    {
        $this->connection->pdo()->prepare('DELETE FROM auth_browser_sessions WHERE session_digest = ?')
            ->execute([self::digest($session)]);
    }

    public static function digest(SessionInterface $session): string
    {
        return hash('sha256', $session->id);
    }

    private function lifetime(): int
    {
        return max(1, $this->config->getInt('session.lifetime', 7200) ?? 7200);
    }
}
