<?php

declare(strict_types=1);

namespace DocKeeper\Support;

use InvalidArgumentException;
use JsonException;
use RuntimeException;

/**
 * Short-lived token for the public support form.
 *
 * The configured secret never reaches the browser. index.php embeds a signed,
 * expiring token made from that secret, and send-email.php verifies it. When no
 * secret is configured, a session-bound random token is used instead so local
 * development still works without a hardcoded secret.
 */
final class SupportFormToken
{
    private const TTL_SECONDS = 900;
    private const SESSION_KEY = 'dockeeper_support_token';

    /** Issue a signed token. */
    public static function issue(string $secret): string
    {
        if ($secret === '') {
            throw new InvalidArgumentException('Support form secret is not configured.');
        }

        $now = time();

        try {
            $payload = self::base64UrlEncode(json_encode([
                'iat'   => $now,
                'exp'   => $now + self::TTL_SECONDS,
                'nonce' => bin2hex(random_bytes(12)),
            ], JSON_THROW_ON_ERROR));
        } catch (JsonException $exception) {
            throw new RuntimeException('Unable to create support token.', 0, $exception);
        }

        return $payload . '.' . hash_hmac('sha256', $payload, $secret);
    }

    /** Verify a signed token without exposing the secret. */
    public static function verify(string $token, string $secret): bool
    {
        if ($secret === '' || substr_count($token, '.') !== 1) {
            return false;
        }

        [$payload, $signature] = explode('.', $token, 2);
        if ($payload === '' || $signature === '') {
            return false;
        }

        $expected = hash_hmac('sha256', $payload, $secret);
        if (!hash_equals($expected, $signature)) {
            return false;
        }

        $json = self::base64UrlDecode($payload);
        if ($json === false) {
            return false;
        }

        try {
            $data = json_decode($json, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return false;
        }

        if (!is_array($data)) {
            return false;
        }

        $iat = $data['iat'] ?? null;
        $exp = $data['exp'] ?? null;
        $nonce = $data['nonce'] ?? null;
        if (!is_int($iat) || !is_int($exp) || !is_string($nonce) || strlen($nonce) < 16) {
            return false;
        }

        $now = time();

        return $iat <= $now + 60
            && $exp > $now
            && $exp <= $iat + self::TTL_SECONDS + 60;
    }

    /** Issue a random token tied to the current PHP session. */
    public static function issueSession(): string
    {
        self::startSession();

        $token = bin2hex(random_bytes(24));
        $_SESSION[self::SESSION_KEY] = [
            'token' => $token,
            'exp'   => time() + self::TTL_SECONDS,
        ];

        return $token;
    }

    /** Verify a session token. It is consumed only after a successful send. */
    public static function verifySession(string $token): bool
    {
        self::startSession();

        $stored = $_SESSION[self::SESSION_KEY] ?? null;
        if (!is_array($stored) || !isset($stored['token'], $stored['exp'])) {
            return false;
        }

        $expected = $stored['token'];
        $exp = $stored['exp'];

        return is_string($expected)
            && is_int($exp)
            && $exp > time()
            && hash_equals($expected, $token);
    }

    /** Invalidate the session token after the support mail has been sent. */
    public static function consumeSession(): void
    {
        self::startSession();
        unset($_SESSION[self::SESSION_KEY]);
    }

    private static function startSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        if (PHP_VERSION_ID >= 70300) {
            session_set_cookie_params([
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
        }

        session_start();
    }

    private static function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    private static function base64UrlDecode(string $value): string|false
    {
        $padded = strtr($value, '-_', '+/');
        $remainder = strlen($padded) % 4;
        if ($remainder === 1) {
            return false;
        }
        if ($remainder > 0) {
            $padded .= str_repeat('=', 4 - $remainder);
        }

        return base64_decode($padded, true);
    }
}
