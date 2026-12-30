<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\User;
use MonkeysLegion\Auth\Contract\ChallengeReplayStoreInterface;
use MonkeysLegion\Auth\Contract\TotpReplayStoreInterface;
use MonkeysLegion\Auth\Service\PasswordHasher;
use MonkeysLegion\Auth\TwoFactor\TotpProvider;
use MonkeysLegion\Database\Contracts\ConnectionInterface;
use MonkeysLegion\Encryption\Encrypter;
use MonkeysLegion\Session\Contracts\SessionInterface;
use PDO;

final readonly class AccountDeletion
{
    public function __construct(
        private ConnectionInterface $connection,
        private PasswordHasher $passwords,
        private TotpProvider $totp,
        private Encrypter $encrypter,
        private ChallengeReplayStoreInterface $replay,
    ) {
    }

    public function delete(
        User $user,
        SessionInterface $session,
        #[\SensitiveParameter] string $password,
        #[\SensitiveParameter] string $code,
    ): bool {
        if ($password === '' || strlen($password) > 72 || str_contains($password, "\0")) {
            return false;
        }
        return AccountTransaction::run($this->connection->pdo(), function (PDO $db) use ($user, $session, $password, $code): bool {
            $id = $user->id;
            $row = AccountTransaction::lockUser($db, $id);
            if ($row === null || (int) $row['token_version'] !== $user->getTokenVersion()
                || $row['email_verified_at'] === null || $row['password_hash'] === null
                || !$this->passwords->verify($password, $row['password_hash'])) {
                return false;
            }
            // Lock the actual device record too: a simultaneous remote revocation either
            // wins before this check or waits until this already-authorized deletion ends.
            $lock = $db->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite' ? '' : ' FOR UPDATE';
            $device = $db->prepare('SELECT id FROM auth_browser_sessions'
                . ' WHERE session_digest = ? AND user_id = ? AND token_version = ? AND expires_at > ?' . $lock);
            $device->execute([BrowserSessions::digest($session), $id, $user->getTokenVersion(), time()]);
            $active = $device->fetchColumn() !== false;
            $device->closeCursor();
            if (!$active || (is_string($row['two_factor_secret']) && !$this->verifyTotp($id, $row['two_factor_secret'], $code))) {
                return false;
            }

            StarterAccountService::deleteActionsFor($db, $id);
            $db->prepare('DELETE FROM auth_totp_enrollments WHERE user_id = ?')->execute([$id]);
            $db->prepare('DELETE FROM auth_totp_recovery_codes WHERE user_id = ?')->execute([$id]);
            $db->prepare('DELETE FROM auth_browser_sessions WHERE user_id = ?')->execute([$id]);
            // The optional Live passkey schema cascades from this row in the same transaction.
            $delete = $db->prepare('DELETE FROM users WHERE id = ?');
            $delete->execute([$id]);
            if ($delete->rowCount() !== 1) {
                throw new \RuntimeException('Expected to delete exactly one account.');
            }
            return true;
        });
    }

    private function verifyTotp(int $id, #[\SensitiveParameter] string $stored, #[\SensitiveParameter] string $code): bool
    {
        if (!$this->replay instanceof TotpReplayStoreInterface || preg_match('/\A[0-9]{6}\z/', $code) !== 1) {
            return false;
        }
        $secret = str_starts_with($stored, 'enc:v1:') ? $this->encrypter->decryptString(substr($stored, 7)) : $stored;
        $step = $this->totp->matchingStep($secret, $code);
        // Auth state is outside SQL: even after a rollback this code cannot be retried.
        return $step !== null && $this->replay->advanceTotpStep($id, $step);
    }
}
