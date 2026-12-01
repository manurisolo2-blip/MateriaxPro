<?php

namespace App\Libraries;

use App\Models\UserModel;
use Config\Database;

/**
 * Autenticación persistente firmada con HMAC-SHA256 (v2).
 * No almacena PII ni roles en la cookie; revalida usuario y hash de contraseña en BD.
 */
class PersistentAuth
{
    public const COOKIE_NAME         = 'materiax_auth';
    public const COOKIE_LIFETIME     = 604800; // 7 días
    public const RENEW_AFTER_SECONDS = 86400;

    private const SESSION_KEYS = [
        'user_id', 'nombre', 'email', 'cuit', 'telefono',
        'rubro', 'ciudad', 'provincia', 'direccion', 'rol', 'isLoggedIn',
    ];

    public static function persistUser(array $userData, ?string $passwordHash = null): void
    {
        $userId = (int) ($userData['user_id'] ?? $userData['id'] ?? 0);
        if ($userId <= 0) {
            return;
        }

        $hash = $passwordHash ?? (string) ($userData['password'] ?? '');
        if ($hash === '') {
            try {
                $row  = (new UserModel())->select('password')->find($userId);
                $hash = (string) ($row['password'] ?? '');
            } catch (\Throwable) {
                $hash = '';
            }
        }
        if ($hash === '') {
            return;
        }

        $now     = time();
        $payload = [
            'v'   => 2,
            'uid' => $userId,
            'iat' => $now,
            'exp' => $now + self::COOKIE_LIFETIME,
            'pwh' => self::passwordFingerprint($hash),
        ];

        self::sendCookie(self::encodeToken($payload), $now + self::COOKIE_LIFETIME);
    }

    public static function syncFromSession(?string $passwordHash = null): void
    {
        $session = session();
        $userId  = (int) $session->get('user_id');
        if (!$session->get('isLoggedIn') || $userId <= 0) {
            return;
        }
        self::persistUser(['user_id' => $userId], $passwordHash);
    }

    public static function ensureSession(): bool
    {
        $session = session();
        if ($session->get('isLoggedIn') && (int) $session->get('user_id') > 0) {
            $existing = self::readValidPayload();
            if ($existing === null || ((int) ($existing['iat'] ?? 0) < (time() - self::RENEW_AFTER_SECONDS))) {
                self::syncFromSession();
            }
            return true;
        }

        if (($payload = self::readValidPayload()) === null) {
            return false;
        }

        try {
            $user = (new UserModel())->find((int) $payload['uid']);
        } catch (\Throwable) {
            return false;
        }

        if (
            !$user
            || ($user['estado'] ?? '') !== 'activo'
            || empty($user['password'])
            || !hash_equals(self::passwordFingerprint((string) $user['password']), (string) ($payload['pwh'] ?? ''))
        ) {
            self::clear();
            return false;
        }

        $session->regenerate();
        $session->set([
            'user_id'    => (int) $user['id'],
            'nombre'     => (string) ($user['nombre'] ?? ''),
            'email'      => (string) ($user['email'] ?? ''),
            'cuit'       => (string) ($user['cuit'] ?? ''),
            'telefono'   => (string) ($user['telefono'] ?? ''),
            'rubro'      => (string) ($user['rubro'] ?? ''),
            'ciudad'     => (string) ($user['ciudad'] ?? ''),
            'provincia'  => (string) ($user['provincia'] ?? ''),
            'direccion'  => (string) ($user['direccion'] ?? ''),
            'rol'        => (string) (($user['rol'] ?? '') ?: 'empresa'),
            'isLoggedIn' => true,
        ]);

        if (((int) ($payload['iat'] ?? 0)) < (time() - self::RENEW_AFTER_SECONDS)) {
            self::persistUser($user, (string) $user['password']);
        }
        return true;
    }

    public static function readValidPayload(): ?array
    {
        $raw = $_COOKIE[self::COOKIE_NAME] ?? '';
        if (!is_string($raw) || !str_contains($raw, '.')) {
            return null;
        }

        [$payloadB64, $sigB64] = explode('.', $raw, 2);
        if ($payloadB64 === '' || $sigB64 === '') {
            return null;
        }

        $expected = self::b64UrlEncode(hash_hmac('sha256', $payloadB64, self::getSecretKey(), true));
        if (!hash_equals($expected, $sigB64)) {
            return null;
        }

        $json = self::b64UrlDecode($payloadB64);
        $data = $json !== false ? json_decode($json, true) : null;
        if (!is_array($data)) {
            return null;
        }

        $now = time();
        if (
            (int) ($data['v'] ?? 0) !== 2
            || (int) ($data['uid'] ?? 0) <= 0
            || (int) ($data['exp'] ?? 0) < $now
            || (int) ($data['iat'] ?? 0) > ($now + 60)
            || empty($data['pwh'])
            || !is_string($data['pwh'])
        ) {
            return null;
        }

        return $data;
    }

    public static function clear(): void
    {
        unset($_COOKIE[self::COOKIE_NAME]);
        self::sendCookie('', time() - 3600);
        $session = session();
        $session->remove(self::SESSION_KEYS);
        $session->destroy();
    }

    private static function passwordFingerprint(string $passwordHash): string
    {
        return substr(hash_hmac('sha256', $passwordHash, self::getSecretKey()), 0, 32);
    }

    private static function encodeToken(array $payload): string
    {
        $body = self::b64UrlEncode((string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        return $body . '.' . self::b64UrlEncode(hash_hmac('sha256', $body, self::getSecretKey(), true));
    }

    private static function sendCookie(string $value, int $expires): void
    {
        if ($value !== '') {
            $_COOKIE[self::COOKIE_NAME] = $value;
        }
        if (is_cli() || headers_sent()) {
            return;
        }

        $https = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
            || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https'
            || ((int) ($_SERVER['SERVER_PORT'] ?? 80) === 443);

        setcookie(self::COOKIE_NAME, $value, [
            'expires'  => $expires,
            'path'     => '/',
            'domain'   => '',
            'secure'   => $https,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    private static function getSecretKey(): string
    {
        $keys = [
            'APP_AUTH_SECRET', 'encryption.key', 'MP_ACCESS_TOKEN', 'MP_WEBHOOK_SECRET',
            'POSTGRES_URL', 'POSTGRES_URL_NON_POOLING', 'SUPABASE_DB_URL', 'DATABASE_URL', 'TIDB_PASSWORD',
        ];
        $secrets = [];
        foreach ($keys as $k) {
            $val = Database::resolveEnv([$k]);
            if ($val !== null && $val !== '') {
                $secrets[] = $val;
            }
        }

        if ($secrets !== []) {
            return hash_hmac('sha256', 'materiax_persistent_auth_v2', implode('|', $secrets), true);
        }

        $secretFile = WRITEPATH . '.auth_secret';
        $localKey   = '';
        if (is_file($secretFile)) {
            $localKey = trim((string) @file_get_contents($secretFile));
        }
        if ($localKey === '') {
            $localKey = bin2hex(random_bytes(32));
            if (@file_put_contents($secretFile, $localKey, LOCK_EX) !== false) {
                @chmod($secretFile, 0600);
            } else {
                static $ephemeralKey = null;
                $ephemeralKey ??= $localKey;
                $localKey = $ephemeralKey;
            }
        }

        return hash_hmac('sha256', 'materiax_persistent_auth_v2', $localKey, true);
    }

    private static function b64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    private static function b64UrlDecode(string $data): string|false
    {
        $pad = strlen($data) % 4;
        if ($pad > 0) {
            $data .= str_repeat('=', 4 - $pad);
        }
        return base64_decode(strtr($data, '-_', '+/'), true);
    }
}
