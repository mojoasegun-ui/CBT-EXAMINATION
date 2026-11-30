<?php
declare(strict_types=1);

namespace ExamCore\Services;

use ExamCore\Core\Database;
use Throwable;

/**
 * Real platform figures for public pages (the sign-in page): schools, students, exams taken, questions.
 * Only true counts are shown, never estimates. Cached in a small file for 10 minutes so a busy sign-in page costs
 * at most one set of queries every 10 minutes; if the database is unavailable the page simply shows no figures.
 */
final class PlatformStats
{
    private const TTL = 600;

    public function __construct(private readonly Database $database, private readonly string $cacheFile)
    {
    }

    /** @return array{schools:int, students:int, exams:int, questions:int}|null */
    public function get(): ?array
    {
        $cached = @json_decode((string) @file_get_contents($this->cacheFile), true);
        if (is_array($cached) && isset($cached['at'], $cached['stats']) && time() - (int) $cached['at'] < self::TTL) {
            return $cached['stats'];
        }
        try {
            $pdo = $this->database->connection();
            $p = $this->database->tablePrefix();
            $one = static fn (string $sql): int => (int) $pdo->query($sql)->fetchColumn();
            $stats = [
                'schools' => $one("SELECT COUNT(*) FROM {$p}schools WHERE status IN ('trial', 'active')"),
                'students' => $one("SELECT COUNT(*) FROM {$p}student_profiles WHERE status = 'active'"),
                // School exams written (CBT or scanned paper), mock exams and free practice sessions completed.
                'exams' => $one("SELECT COUNT(*) FROM {$p}exam_sittings WHERE status <> 'in_progress'")
                    + $one("SELECT COUNT(*) FROM {$p}attempts WHERE submitted_at IS NOT NULL")
                    + $one("SELECT COUNT(*) FROM {$p}practice_sessions WHERE status = 'submitted'"),
                'questions' => $one("SELECT COUNT(*) FROM {$p}bank_questions WHERE status = 'published' AND key_only = 0"),
            ];
        } catch (Throwable) {
            return null;
        }
        @file_put_contents($this->cacheFile, json_encode(['at' => time(), 'stats' => $stats]), LOCK_EX);
        return $stats;
    }
}
