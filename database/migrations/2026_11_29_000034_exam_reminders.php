<?php
declare(strict_types=1);

use ExamCore\Core\Database\Migration;
use ExamCore\Core\Database\Schema;

/**
 * Exam reminders already sent: one row per exam, kind ("day" = the evening before, "soon" = 30 minutes before,
 * "teacher" = the teacher's own reminder) and person, so nobody is reminded twice and big classes can be sent in batches.
 */
return new class extends Migration {
    public function up(Schema $schema): void
    {
        $p = $schema->prefix();
        $schema->exec("CREATE TABLE IF NOT EXISTS {$schema->table('exam_reminders')} (
            exam_id BIGINT UNSIGNED NOT NULL,
            kind VARCHAR(10) NOT NULL,
            user_id BIGINT UNSIGNED NOT NULL,
            sent_at DATETIME NOT NULL,
            PRIMARY KEY (exam_id, kind, user_id),
            KEY idx_{$p}reminders_sent (sent_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    public function down(Schema $schema): void
    {
        $schema->exec('DROP TABLE IF EXISTS ' . $schema->table('exam_reminders'));
    }
};
