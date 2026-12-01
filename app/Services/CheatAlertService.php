<?php
declare(strict_types=1);

namespace ExamCore\Services;

use ExamCore\Core\Database;
use PDO;
use Throwable;

/**
 * Tells the school straight away when a student keeps breaking the exam rules (left the app, left full screen, copied,
 * camera off, no face, another face, a different face). Once a sitting reaches ALERT_AT warnings (or the exam's own lower
 * warning limit), every school admin and the teacher who set the exam get one push notification with who, which exam, how
 * many warnings and what happened. Tapping it opens the student's exam report, with the timeline and camera photos.
 * One alert per sitting: the 'alert_sent' event is the marker, so nothing needs a new table.
 */
final class CheatAlertService
{
    public const ALERT_AT = 2;

    /** Event type => plain words for the alert. */
    private const WORDS = [
        'focus_lost' => 'left the exam app', 'fullscreen_exit' => 'left full screen', 'copy_attempt' => 'tried to copy',
        'print_attempt' => 'tried to print', 'devtools' => 'opened developer tools', 'camera_off' => 'turned the camera off',
        'no_face' => 'no face on camera', 'multiple_faces' => 'another face on camera', 'face_mismatch' => 'face did not match the school photo',
    ];

    public function __construct(private readonly Database $database, private readonly PushService $push)
    {
    }

    /** Threshold for an exam: 2, or the exam's warning limit when that is lower. */
    public static function threshold(array $exam): int
    {
        $max = (int) ($exam['settings']['max_warnings'] ?? 0);
        return $max > 0 ? min(self::ALERT_AT, $max) : self::ALERT_AT;
    }

    /** Call after warnings may have changed. Never throws: an alert must not break a student's exam. Returns true when sent. */
    public function check(array $exam, int $sittingId): bool
    {
        try {
            $px = $this->database->tablePrefix();
            $pdo = $this->database->connection();
            $st = $pdo->prepare("SELECT s.id, s.school_id, s.exam_id, s.status, s.warnings, u.name, sp.admission_no, c.name AS class_name
                FROM {$px}exam_sittings s JOIN {$px}users u ON u.id = s.student_id
                LEFT JOIN {$px}student_profiles sp ON sp.user_id = s.student_id LEFT JOIN {$px}school_classes c ON c.id = sp.class_id
                WHERE s.id = ?");
            $st->execute([$sittingId]);
            $s = $st->fetch(PDO::FETCH_ASSOC);
            if ($s === false || (int) $s['warnings'] < self::threshold($exam) || (int) $s['exam_id'] !== (int) $exam['id']) {
                return false;
            }
            // Claim the alert atomically: insert the marker only if there is none yet.
            $claim = $pdo->prepare("INSERT INTO {$px}exam_sitting_events (sitting_id, type, detail, created_at)
                SELECT ?, 'alert_sent', ?, ? FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM {$px}exam_sitting_events WHERE sitting_id = ? AND type = 'alert_sent')");
            $claim->execute([$sittingId, 'School told at ' . (int) $s['warnings'] . ' warnings', gmdate('Y-m-d H:i:s'), $sittingId]);
            if ($claim->rowCount() !== 1) {
                return false;
            }
            $ev = $pdo->prepare("SELECT type FROM {$px}exam_sitting_events WHERE sitting_id = ? ORDER BY id");
            $ev->execute([$sittingId]);
            $counts = [];
            foreach ($ev->fetchAll(PDO::FETCH_COLUMN) as $type) {
                if (isset(self::WORDS[$type])) {
                    $counts[self::WORDS[$type]] = ($counts[self::WORDS[$type]] ?? 0) + 1;
                }
            }
            $what = [];
            foreach ($counts as $words => $n) {
                $what[] = $words . ($n > 1 ? ' ×' . $n : '');
            }
            $who = $s['name'] . ($s['class_name'] ? ' (' . $s['class_name'] . ')' : '');
            $title = 'Cheating alert: ' . $who;
            $body = $exam['title'] . ' · ' . (int) $s['warnings'] . ' warnings' . ($what ? ': ' . implode(', ', $what) : '')
                . (in_array($s['status'], ['auto_submitted'], true) ? '. The exam was submitted automatically.' : '. Tap to see the timeline and camera photos.');
            $users = $pdo->prepare("SELECT id FROM {$px}users WHERE school_id = ? AND status = 'active' AND (role = 'school_admin' OR id = ?)");
            $users->execute([(int) $s['school_id'], (int) ($exam['created_by'] ?? 0)]);
            $ids = array_map('intval', $users->fetchAll(PDO::FETCH_COLUMN));
            $this->push->notify($ids, (int) $s['school_id'], 'cheat', $title, $body, '/school/exams/' . (int) $exam['id'] . '/sittings/' . $sittingId);
            return $ids !== [];
        } catch (Throwable) {
            return false;
        }
    }
}
