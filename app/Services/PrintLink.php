<?php
declare(strict_types=1);

namespace ExamCore\Services;

/**
 * Signed, expiring links a teacher sends to a print shop (e.g. on WhatsApp) so the shop can open and print an exam's
 * question paper ('q') or answer sheets ('s') without an account. The link names the school, exam and what to print; the
 * HMAC (keyed with APP_KEY) stops anyone changing it, and it stops working after its expiry.
 */
final class PrintLink
{
    public const DAYS = 7;
    public const KINDS = ['q' => 'question paper', 's' => 'answer sheets'];

    public static function make(int $schoolId, int $examId, string $kind, ?int $now = null): string
    {
        $expires = ($now ?? time()) + self::DAYS * 86400;
        $payload = 'p' . $kind . '-' . $schoolId . '-' . $examId . '-' . base_convert((string) $expires, 10, 36);
        return $payload . '-' . self::sign($payload);
    }

    /** @return array{kind:string, school:int, exam:int, expires:int}|null null when altered, unknown or expired */
    public static function read(string $token, ?int $now = null): ?array
    {
        if (!preg_match('/^p([qs])-(\d{1,10})-(\d{1,12})-([0-9a-z]{1,10})-([a-f0-9]{20})$/', $token, $m)) {
            return null;
        }
        $payload = 'p' . $m[1] . '-' . $m[2] . '-' . $m[3] . '-' . $m[4];
        if (!hash_equals(self::sign($payload), $m[5])) {
            return null;
        }
        $expires = (int) base_convert($m[4], 36, 10);
        if ($expires < ($now ?? time())) {
            return null;
        }
        return ['kind' => $m[1], 'school' => (int) $m[2], 'exam' => (int) $m[3], 'expires' => $expires];
    }

    private static function sign(string $payload): string
    {
        return substr(hash_hmac('sha256', $payload, 'examcore-print|' . (string) (env('APP_KEY') ?: 'local')), 0, 20);
    }
}
