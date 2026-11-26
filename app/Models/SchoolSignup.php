<?php
declare(strict_types=1);

namespace ExamCore\Models;

use ExamCore\Core\Model;

/** A pending self-service school sign-up, waiting for its emailed link to be confirmed. */
final class SchoolSignup extends Model
{
    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /** A real token is 64 lowercase hex characters; anything else is never looked up. */
    public static function wellFormed(string $token): bool
    {
        return preg_match('/^[a-f0-9]{64}$/', $token) === 1;
    }

    /** @param array<string, mixed> $data */
    public function create(array $data): int
    {
        return $this->insertRow('school_signups', $data);
    }

    /** @return array<string, mixed>|null the open (unused, unexpired) sign-up for this token */
    public function openByToken(string $token): ?array
    {
        if (!self::wellFormed($token)) {
            return null;
        }
        return $this->row('SELECT * FROM ' . $this->table('school_signups') . ' WHERE token_hash = ? AND verified_at IS NULL AND expires_at > ? LIMIT 1', [self::hashToken($token), self::now()]);
    }

    /** Take the row for update inside a transaction, so two clicks cannot create two schools. @return array<string, mixed>|null */
    public function lockOpen(string $token): ?array
    {
        if (!self::wellFormed($token)) {
            return null;
        }
        return $this->row('SELECT * FROM ' . $this->table('school_signups') . ' WHERE token_hash = ? AND verified_at IS NULL AND expires_at > ? LIMIT 1 FOR UPDATE', [self::hashToken($token), self::now()]);
    }

    /** @return array<string, mixed>|null the newest unconfirmed, unexpired sign-up for this email */
    public function latestOpenByEmail(string $email): ?array
    {
        return $this->row('SELECT * FROM ' . $this->table('school_signups') . ' WHERE email = ? AND verified_at IS NULL AND expires_at > ? ORDER BY id DESC LIMIT 1', [$email, self::now()]);
    }

    public function expire(int $id): void
    {
        $this->run('UPDATE ' . $this->table('school_signups') . ' SET expires_at = ? WHERE id = ?', [gmdate('Y-m-d H:i:s', time() - 1), $id]);
    }

    public function markVerified(int $id, int $schoolId): void
    {
        $this->run('UPDATE ' . $this->table('school_signups') . ' SET verified_at = ?, school_id = ?, password_hash = \'\' WHERE id = ?', [self::now(), $schoolId, $id]);
    }

    /** Sign-ups started from this email or this address recently, for the anti-flood limits. */
    public function recentCount(string $email, ?string $ip, int $seconds): array
    {
        $since = gmdate('Y-m-d H:i:s', time() - $seconds);
        return [
            'email' => (int) $this->scalar('SELECT COUNT(*) FROM ' . $this->table('school_signups') . ' WHERE email = ? AND created_at >= ?', [$email, $since]),
            'ip' => $ip === null ? 0 : (int) $this->scalar('SELECT COUNT(*) FROM ' . $this->table('school_signups') . ' WHERE ip = ? AND created_at >= ?', [$ip, $since]),
        ];
    }

    /** Slugs people are about to use, so two open sign-ups cannot reserve the same address. */
    public function slugReserved(string $slug): bool
    {
        return (int) $this->scalar('SELECT COUNT(*) FROM ' . $this->table('school_signups') . ' WHERE slug = ? AND verified_at IS NULL AND expires_at > ?', [$slug, self::now()]) > 0;
    }

    /** Remove unconfirmed sign-ups that have expired, and confirmed ones after 30 days (the school exists by then). */
    public function purge(): int
    {
        return $this->run('DELETE FROM ' . $this->table('school_signups') . ' WHERE (verified_at IS NULL AND expires_at < ?) OR (verified_at IS NOT NULL AND verified_at < ?)',
            [self::now(), gmdate('Y-m-d H:i:s', time() - 30 * 86400)]);
    }
}
