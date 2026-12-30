<?php

declare(strict_types=1);

namespace App\Service;

use PDO;

/**
 * Serialize account-owned inserts and deletion on the users row.
 *
 * @phpstan-type LockedUserRow array{id: int|string, email: string|null, token_version: int|string|null, email_verified_at: string|null, password_hash: string|null, two_factor_secret: string|null}
 */
final class AccountTransaction
{
    /**
     * @template T
     * @param callable(PDO): T $work
     * @return T
     */
    public static function run(PDO $db, callable $work): mixed
    {
        if ($db->inTransaction() || $db->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION) {
            throw new \LogicException('Account writes require their own exception-mode transaction.');
        }
        $db->beginTransaction();
        try {
            $result = $work($db);
            if (!$db->commit()) {
                throw new \RuntimeException('Could not commit the account change.');
            }
            return $result;
        } catch (\Throwable $error) {
            self::rollBackIfActive($db);
            throw $error;
        }
    }

    public static function rollBackIfActive(PDO $db): void
    {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
    }

    /** @return LockedUserRow|null */
    public static function lockUser(PDO $db, int $id): ?array
    {
        // SQLite serializes writers; if a concurrent write invalidates this read
        // snapshot, the attempted write fails instead of inserting stale data.
        $lock = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite' ? '' : ' FOR UPDATE';
        $stmt = $db->prepare('SELECT id, email, token_version, email_verified_at, password_hash, two_factor_secret'
            . ' FROM users WHERE id = ?' . $lock);
        $stmt->execute([$id]);
        /** @var LockedUserRow|false $row */
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        $stmt->closeCursor();
        return $row === false ? null : $row;
    }
}
