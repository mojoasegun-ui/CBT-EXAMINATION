<?php
declare(strict_types=1);

namespace ExamCore\Services;

use DateTimeImmutable;
use DateTimeZone;
use ExamCore\Core\Database;
use ExamCore\Models\Notification;
use ExamCore\Models\SchoolExam;
use PDO;

/**
 * Exam reminders, run by the scheduler every couple of minutes:
 *   day     - the evening before (from 17:00 school time), every active student of the exam's classes
 *   teacher - at the same time, the teacher who set the exam
 *   soon    - 30 minutes before a CBT exam starts (not for paper tests, which happen in class)
 * Each person gets each reminder once (exam_reminders). Notifications are stored here; the existing push:drain task
 * wakes the phones, so a run stays short even for a big school. A school can switch reminders off under Exam rules.
 */
final class ExamReminderService
{
    public const EVENING_HOUR = 17;
    public const SOON_MINUTES = 30;

    public function __construct(private readonly Database $database, private readonly Notification $notes, private readonly ExamRulesService $rules)
    {
    }

    private function pdo(): PDO
    {
        return $this->database->connection();
    }

    private function t(string $table): string
    {
        return $this->database->tablePrefix() . $table;
    }

    /** Send what is due; at most $limit notifications per run (the rest follow on the next run). */
    public function run(int $limit = 200, ?int $now = null): int
    {
        $now ??= time();
        try {
            $this->pdo()->query('SELECT 1 FROM ' . $this->t('exam_reminders') . ' LIMIT 1');
            $exams = $this->upcoming($now);
        } catch (\PDOException) {
            return 0; // database update 034 not applied yet: wait quietly
        }
        $sent = 0;
        foreach ($exams as $exam) {
            if ($sent >= $limit) {
                break;
            }
            if (!$this->rules->rules((int) $exam['school_id'])['reminders']) {
                continue;
            }
            foreach (self::dueKinds($exam, $now) as $kind) {
                $sent += $this->send($exam, $kind, $limit - $sent);
                if ($sent >= $limit) {
                    break;
                }
            }
        }
        return $sent;
    }

    /**
     * Which reminders are due for this exam at this moment.
     *
     * @param array{starts_at: string, settings: array<string, mixed>} $exam
     * @return list<string>
     */
    public static function dueKinds(array $exam, int $now): array
    {
        $start = (new DateTimeImmutable($exam['starts_at'], new DateTimeZone('UTC')))->getTimestamp();
        if ($start <= $now) {
            return [];
        }
        $kinds = [];
        $local = (new DateTimeImmutable('@' . $start))->setTimezone(new DateTimeZone(date_default_timezone_get()));
        $evening = $local->modify('-1 day')->setTime(self::EVENING_HOUR, 0)->getTimestamp();
        $paper = ($exam['settings']['delivery'] ?? 'cbt') === 'paper';
        // The evening before; an exam published later than that still gets it. A CBT exam starting within three hours gets only
        // the 30-minute reminder; a paper test "starts" at midnight (it is written in class that day), so it is reminded until then.
        if ($now >= $evening && ($paper || $start - $now > 3 * 3600)) {
            $kinds[] = 'day';
            $kinds[] = 'teacher';
        }
        if (!$paper && $start - $now <= (self::SOON_MINUTES + 5) * 60) {
            $kinds[] = 'soon';
        }
        return $kinds;
    }

    /** The reminder text for one student or teacher. @return array{0:string, 1:string, 2:string} title, body, url */
    public static function message(string $kind, array $exam, string $firstName, int $classSize = 0): array
    {
        $hello = $firstName !== '' ? 'Hello ' . mb_substr($firstName, 0, 30) : 'Hello';
        $title = mb_substr((string) $exam['title'], 0, 70);
        $subjects = $exam['subjects'] !== [] ? ' (' . mb_substr(implode(', ', $exam['subjects']), 0, 50) . ')' : '';
        $paper = ($exam['settings']['delivery'] ?? 'cbt') === 'paper';
        $time = local_date((string) $exam['starts_at'], 'g:i a');
        $day = local_date((string) $exam['starts_at'], 'l j M');
        return match ($kind) {
            'day' => $paper
                ? [$hello . ', test tomorrow', $title . $subjects . ' holds in class tomorrow, ' . $day . '. Revise well!', '/student']
                : [$hello . ', exam tomorrow at ' . $time, $title . $subjects . ' is tomorrow, ' . $day . ' at ' . $time . ' on the CBT (' . (int) $exam['duration_minutes'] . ' min). Revise well and remember your sign-in.', '/student'],
            'soon' => [$title . ' starts in ' . self::SOON_MINUTES . ' minutes', $hello . ', get ready: it starts at ' . $time . '. Sign in a few minutes early and keep your phone or computer charged.', '/student'],
            default => [$hello . ', your exam is tomorrow', '“' . $title . '” ' . ($paper ? 'holds in class' : 'starts at ' . $time) . ' tomorrow for ' . $classSize . ' student' . ($classSize === 1 ? '' : 's') . '. Check that everything is ready.', '/school/exams/' . (int) $exam['id']],
        };
    }

    /** @return list<array<string, mixed>> published exams starting in the next 40 hours, in schools that are open */
    private function upcoming(int $now): array
    {
        $st = $this->pdo()->prepare('SELECT e.id, e.school_id, e.title, e.type, e.starts_at, e.duration_minutes, e.settings, e.created_by
            FROM ' . $this->t('school_exams') . ' e JOIN ' . $this->t('schools') . " s ON s.id = e.school_id
            WHERE e.status = 'published' AND e.type <> 'practice' AND s.status IN ('trial', 'active')
              AND e.starts_at > ? AND e.starts_at <= ? ORDER BY e.starts_at LIMIT 100");
        $st->execute([gmdate('Y-m-d H:i:s', $now), gmdate('Y-m-d H:i:s', $now + 40 * 3600)]);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $e) {
            $e['settings'] = json_decode((string) $e['settings'], true) ?: [];
            $out[] = $e;
        }
        return $out;
    }

    /** Send one kind of reminder for one exam to everyone who has not had it yet. */
    private function send(array $exam, string $kind, int $limit): int
    {
        if ($limit <= 0) {
            return 0;
        }
        $examId = (int) $exam['id'];
        $schoolId = (int) $exam['school_id'];
        $classIds = $this->classIds($examId);
        if ($classIds === []) {
            return 0;
        }
        $in = implode(',', array_fill(0, count($classIds), '?'));
        [$deptSql, $deptParams] = SchoolExam::departmentSql($exam);
        $students = 'SELECT sp.user_id FROM ' . $this->t('student_profiles') . ' sp JOIN ' . $this->t('school_classes') . " c ON c.id = sp.class_id
            WHERE sp.school_id = ? AND sp.status = 'active' AND sp.class_id IN ({$in})" . $deptSql;
        if ($kind === 'teacher') {
            $done = $this->pdo()->prepare('SELECT 1 FROM ' . $this->t('exam_reminders') . ' WHERE exam_id = ? AND kind = ? LIMIT 1');
            $done->execute([$examId, 'teacher']);
            if ($done->fetchColumn() !== false) {
                return 0;
            }
            $size = $this->pdo()->prepare('SELECT COUNT(*) FROM (' . $students . ') x');
            $size->execute([$schoolId, ...$classIds, ...$deptParams]);
            $targets = $exam['created_by'] !== null ? [(int) $exam['created_by']] : [];
            $classSize = (int) $size->fetchColumn();
        } else {
            $st = $this->pdo()->prepare($students . ' AND sp.user_id NOT IN (SELECT r.user_id FROM ' . $this->t('exam_reminders') . ' r WHERE r.exam_id = ? AND r.kind = ?)
                ORDER BY sp.user_id LIMIT ' . (int) $limit);
            $st->execute([$schoolId, ...$classIds, ...$deptParams, $examId, $kind]);
            $targets = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
            $classSize = 0;
        }
        if ($targets === []) {
            return 0;
        }
        $names = $this->firstNames($targets);
        $exam['subjects'] = $this->subjects($examId);
        $mark = $this->pdo()->prepare('INSERT IGNORE INTO ' . $this->t('exam_reminders') . ' (exam_id, kind, user_id, sent_at) VALUES (?, ?, ?, ?)');
        $sent = 0;
        foreach ($targets as $uid) {
            $mark->execute([$examId, $kind, $uid, gmdate('Y-m-d H:i:s')]);
            if ($mark->rowCount() === 0) {
                continue; // another run got there first
            }
            [$title, $body, $url] = self::message($kind, $exam, $names[$uid] ?? '', $classSize);
            $this->notes->addFor([$uid], $schoolId, 'reminder', $title, $body, $url);
            $sent++;
        }
        return $sent;
    }

    /** @return list<int> */
    private function classIds(int $examId): array
    {
        $st = $this->pdo()->prepare('SELECT class_id FROM ' . $this->t('school_exam_classes') . ' WHERE exam_id = ?');
        $st->execute([$examId]);
        return array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
    }

    /** @return list<string> */
    private function subjects(int $examId): array
    {
        $st = $this->pdo()->prepare('SELECT DISTINCT subject FROM ' . $this->t('school_exam_papers') . ' WHERE exam_id = ? ORDER BY subject');
        $st->execute([$examId]);
        return array_map('strval', $st->fetchAll(PDO::FETCH_COLUMN));
    }

    /** @param list<int> $ids @return array<int, string> */
    private function firstNames(array $ids): array
    {
        $st = $this->pdo()->prepare('SELECT id, name FROM ' . $this->t('users') . ' WHERE id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')');
        $st->execute($ids);
        $out = [];
        foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $out[(int) $r['id']] = (string) strtok(trim((string) $r['name']), ' ');
        }
        return $out;
    }
}
