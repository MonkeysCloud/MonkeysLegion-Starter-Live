<?php

declare(strict_types=1);

use MonkeysLegion\WebAuthn\DTO\RelyingParty;
use MonkeysLegion\WebAuthn\DTO\UserEntity;
use MonkeysLegion\WebAuthn\Enum\UserVerification;
use MonkeysLegion\WebAuthn\Service\WebAuthnService;
use MonkeysLegion\WebAuthn\Storage\PdoChallengeStorage;
use MonkeysLegion\WebAuthn\Storage\PdoCredentialRepository;

// Test router only; never add these endpoints to a starter's public directory.
$root = getenv('ML_PASSKEY_FIXTURE');
$origin = getenv('ML_PASSKEY_FIXTURE_ORIGIN');
$key = getenv('ML_PASSKEY_FIXTURE_KEY');
$documentRoot = $_SERVER['DOCUMENT_ROOT'] ?? null;
if (PHP_SAPI !== 'cli-server' || !$root || !is_string($documentRoot) || $documentRoot === ''
    || ($resolvedRoot = realpath($root)) === false || $resolvedRoot !== realpath($documentRoot)
    || $origin === false || !preg_match('/^http:\/\/localhost:\d+$/D', $origin)
    || $key === false || !preg_match('/^[a-f0-9]{64}$/D', $key)
    || ($_SERVER['REMOTE_ADDR'] ?? '') !== '127.0.0.1'
) {
    http_response_code(404);
    return;
}
$action = $_SERVER['REQUEST_URI'] ?? '';
if ($action === '/' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET') {
    header('Content-Type: text/html; charset=UTF-8');
    echo '<!doctype html><title>Local passkey integration fixture</title>';
    return;
}
$requestKey = $_SERVER['HTTP_X_FIXTURE_KEY'] ?? null;
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || ($_SERVER['HTTP_ORIGIN'] ?? '') !== $origin
    || !is_string($requestKey) || !hash_equals($key, $requestKey)
) {
    http_response_code(403);
    return;
}
header('Content-Type: application/json');
header('Cache-Control: no-store');

require dirname(__DIR__, 2) . '/vendor/autoload.php';

try {
    $input = file_get_contents('php://input', length: 65536);
    if ($input === false) {
        throw new RuntimeException('Could not read fixture body.');
    }
    $decoded = json_decode($input, true, 16, JSON_THROW_ON_ERROR);
    if (!is_array($decoded)) {
        throw new InvalidArgumentException('Fixture body must be an object.');
    }
    $body = [];
    foreach ($decoded as $field => $value) {
        if (!is_string($field) || !is_string($value)) {
            throw new InvalidArgumentException('Fixture body must contain only named string fields.');
        }
        $body[$field] = $value;
    }
    if (!session_start(['use_strict_mode' => true, 'cookie_httponly' => true, 'cookie_samesite' => 'Strict'])) {
        throw new RuntimeException('Could not start fixture session.');
    }
    $sessionId = session_id();
    session_write_close();
    if ($sessionId === false || $sessionId === '') {
        throw new RuntimeException('Fixture session has no ID.');
    }
    $context = hash('sha256', $sessionId);
    $file = $root . '/fixture.sqlite';
    $initialize = !is_file($file);
    $pdo = new PDO('sqlite:' . $file, options: [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $pdo->exec('PRAGMA foreign_keys = ON');
    $tenant = 'browser-fixture';
    $rp = 'localhost';
    $handle = hash('sha256', $key);
    if ($initialize) {
        $schema = file_get_contents(dirname(__DIR__, 2) . '/database/optional/passkey-ownership/sqlite.sql');
        if ($schema === false) {
            throw new RuntimeException('Could not read the fixture schema.');
        }
        $pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY); INSERT INTO users VALUES (1)');
        $pdo->exec($schema);
        $pdo->prepare('INSERT INTO live_passkey_owners VALUES (1, ?, ?, ?, ?)')
            ->execute([$tenant, $rp, $handle, base64_encode($handle)]);
    }
    $verifier = new WebAuthnService(
        rp: new RelyingParty($rp, 'Local passkey fixture'),
        credentials: new PdoCredentialRepository($pdo, $tenant, $rp),
        challenges: new PdoChallengeStorage($pdo, $tenant, $rp),
        allowedOrigins: [$origin],
        challengeContext: $context,
    );
    $uv = UserVerification::Required;
    $encode = static fn (string $id): string => rtrim(strtr(base64_encode($id), '+/', '-_'), '=');
    $remove = static function () use ($body, $verifier, $handle): array {
        $id = base64_decode(strtr($body['id'] ?? '', '-_', '+/'), true);
        if ($id === false || $id === '') {
            throw new InvalidArgumentException('Invalid fixture credential ID.');
        }
        $verifier->deleteCredential($id, $handle);
        return [];
    };
    $result = match ($action) {
        '/register-options' => $verifier->generateRegistrationOptions(
            new UserEntity($handle, 'fixture@example.test', 'Local fixture'),
            userVerification: $uv,
        )->toArray(),
        '/register' => ['id' => $encode($verifier->verifyRegistration($handle, $body, $uv)->credentialId)],
        '/verify-options' => $verifier->generateAuthenticationOptions($handle, $uv)->toArray(),
        '/verify' => ['id' => $encode($verifier->verifyAuthentication($body, $handle, $uv)->credentialId)],
        '/list' => array_map(static fn ($credential): string => $encode($credential->credentialId), $verifier->getCredentials($handle)),
        '/remove' => $remove(),
        default => throw new InvalidArgumentException('Unknown fixture action.'),
    };
    echo json_encode($result, JSON_THROW_ON_ERROR);
} catch (Throwable $error) {
    error_log($error::class . ': ' . $error->getMessage());
    http_response_code(422);
    echo '{}';
}
