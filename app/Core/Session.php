<?php
declare(strict_types=1);

namespace ExamCore\Core;

use RuntimeException;

/**
 * File-backed PHP session that never holds its lock while application code runs.
 *
 * PHP normally locks the session file from session_start() until the request ends, so one
 * slow request (an import, a big report) makes every other click from the same browser wait
 * in line, which users experience as the app "hanging". Here the session is read once and
 * released immediately; each write re-opens it for a moment, applies the change on top of
 * the latest data, and releases it again.
 */
final class Session
{
    private bool $loaded = false;

    /** @param array<string, mixed> $config */
    public function __construct(private readonly array $config, private readonly string $storagePath)
    {
    }

    /** Load the session (and enforce the idle timeout). Kept public for existing callers. */
    public function start(): void
    {
        if ($this->loaded) {
            return;
        }
        $this->open();
        $now = time();
        // A sign-in made with "keep me signed in" lasts its own number of seconds from the last visit; otherwise the idle limit
        // chosen for that kind of user applies (set at sign-in), falling back to the configured lifetime.
        $keep = (int) ($_SESSION['_keep'] ?? 0);
        $lifetime = $keep > 0 ? $keep : (int) ($_SESSION['_idle'] ?? ($this->config['session']['lifetime'] ?? 7200));
        if (isset($_SESSION['_last_activity']) && $now - (int) $_SESSION['_last_activity'] > $lifetime) {
            $_SESSION = [];
            session_regenerate_id(true);
            $keep = 0;
        }
        // Touch at most once a minute: avoids a file write on every single request.
        $touched = false;
        if ($now - (int) ($_SESSION['_last_activity'] ?? 0) >= 60) {
            $_SESSION['_last_activity'] = $now;
            $touched = true;
        }
        $this->close();
        $this->loaded = true;
        if ($touched && $keep > 0) {
            $this->sendCookie($now + $keep); // slide the expiry: someone who visits regularly is never asked to sign in again
        }
    }

    /**
     * How long this sign-in lasts. $keepSeconds > 0: a cookie that survives closing the browser, renewed on every visit.
     * $keepSeconds = 0: ends when the browser closes or after $idleSeconds without activity.
     */
    public function applyLifetime(int $keepSeconds, int $idleSeconds): void
    {
        $this->write(static function () use ($keepSeconds, $idleSeconds): void {
            $_SESSION['_keep'] = max(0, $keepSeconds);
            $_SESSION['_idle'] = max(300, $idleSeconds);
            $_SESSION['_last_activity'] = time();
        });
        $this->sendCookie($keepSeconds > 0 ? time() + $keepSeconds : 0);
    }

    /**
     * Delete session files nobody can use any more (run daily by the scheduler): visitors who never signed in after a day,
     * ordinary sign-ins after a day without activity, and "keep me signed in" ones once their time has passed.
     */
    public function prune(int $limit = 3000): int
    {
        $removed = 0;
        $now = time();
        foreach (glob($this->storagePath . '/sess_*') ?: [] as $file) {
            if ($limit-- <= 0) {
                break;
            }
            $age = $now - (int) @filemtime($file);
            if ($age < 86400) {
                continue;
            }
            $data = (string) @file_get_contents($file, false, null, 0, 4096);
            $keep = preg_match('/_keep\|i:(\d+);/', $data, $m) === 1 ? (int) $m[1] : 0;
            if (!str_contains($data, '_auth|') || $keep === 0 || $age > $keep) {
                $removed += @unlink($file) ? 1 : 0;
            }
        }
        return $removed;
    }

    /** Re-send the session cookie with an expiry (0 = until the browser closes). Same flags as the cookie PHP sets. */
    private function sendCookie(int $expires): void
    {
        $id = session_id();
        if ($id === '' || $id === false || headers_sent()) {
            return;
        }
        $params = session_get_cookie_params();
        setcookie(session_name(), $id, [
            'expires' => $expires,
            'path' => $params['path'],
            'domain' => $params['domain'],
            'secure' => $params['secure'],
            'httponly' => true,
            'samesite' => $params['samesite'] ?: 'Lax',
        ]);
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $this->start();
        return $_SESSION[$key] ?? $default;
    }

    public function set(string $key, mixed $value): void
    {
        $this->write(static function () use ($key, $value): void {
            $_SESSION[$key] = $value;
        });
    }

    public function remove(string $key): void
    {
        $this->start();
        if (!array_key_exists($key, $_SESSION)) {
            return;
        }
        $this->write(static function () use ($key): void {
            unset($_SESSION[$key]);
        });
    }

    /** Store a value for the next request only (status toasts, form errors, old input). */
    public function flash(string $key, mixed $value): void
    {
        $this->write(static function () use ($key, $value): void {
            $_SESSION['_flash'][$key] = $value;
        });
    }

    /** Read and clear a flashed value. */
    public function pull(string $key, mixed $default = null): mixed
    {
        $this->start();
        if (!isset($_SESSION['_flash']) || !array_key_exists($key, $_SESSION['_flash'])) {
            return $default;
        }
        $value = $_SESSION['_flash'][$key];
        $this->write(static function () use ($key): void {
            unset($_SESSION['_flash'][$key]);
        });
        return $value;
    }

    public function regenerate(): void
    {
        $this->start();
        $this->open();
        session_regenerate_id(true);
        $this->close();
    }

    public function destroy(): void
    {
        $this->start();
        $this->open();
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires' => time() - 42000,
                'path' => $params['path'],
                'domain' => $params['domain'],
                'secure' => $params['secure'],
                'httponly' => $params['httponly'],
                'samesite' => $params['samesite'] ?? 'Lax',
            ]);
        }
        session_destroy();
        $this->loaded = false;
    }

    /** Re-open, apply one change on top of the freshest data, release. */
    private function write(callable $change): void
    {
        $this->start();
        $this->open();
        $change();
        $this->close();
    }

    private function open(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        if (headers_sent()) {
            throw new RuntimeException('Session cannot be changed after output has been sent.');
        }
        if (!is_dir($this->storagePath) || !is_writable($this->storagePath)) {
            throw new RuntimeException('Session storage is unavailable.');
        }
        $sameSite = (string) ($this->config['session']['same_site'] ?? 'Lax');
        if (!in_array($sameSite, ['Strict', 'Lax', 'None'], true)) {
            $sameSite = 'Lax';
        }
        $https = (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off')
            || (int) ($_SERVER['SERVER_PORT'] ?? 0) === 443;
        if ($sameSite === 'None' && !$https) {
            $sameSite = 'Lax';
        }
        session_save_path($this->storagePath);
        session_name((string) ($this->config['session']['name'] ?? 'examcore_session'));
        if (!session_start([
            'use_strict_mode' => 1,
            'use_only_cookies' => 1,
            'use_trans_sid' => 0,
            'cookie_httponly' => true,
            'cookie_secure' => $https,
            'cookie_samesite' => $sameSite,
            'cookie_lifetime' => 0,
            'cookie_path' => (string) ($this->config['session']['path'] ?? '/'),
            // Long enough for the longest "keep me signed in" (90 days); expiry itself is enforced in start(), and stale
            // files are removed by the sessions:prune task.
            'gc_maxlifetime' => max((int) ($this->config['session']['lifetime'] ?? 7200), 90 * 86400),
        ])) {
            throw new RuntimeException('Session could not be initialized.');
        }
    }

    private function close(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }
    }
}
