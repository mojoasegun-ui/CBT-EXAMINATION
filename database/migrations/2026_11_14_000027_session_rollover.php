<?php
declare(strict_types=1);

use ExamCore\Core\Database\Migration;
use ExamCore\Core\Database\Schema;

/**
 * Session rollover: a session is open or closed (closed = history), and when a session closes the subjects each class took
 * are saved against it, with names, so in later years "what did SS 2 study in 2026/2027?" can still be answered even after a
 * class or subject is renamed or deleted.
 */
return new class extends Migration {
    public function up(Schema $schema): void
    {
        $p = $schema->prefix();
        $o = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
        $sessions = $schema->table('academic_sessions');

        $schema->addColumnIfMissing('academic_sessions', 'status', "ENUM('open','closed') NOT NULL DEFAULT 'open'");
        $schema->addColumnIfMissing('academic_sessions', 'closed_at', 'DATETIME NULL');
        // Sessions that are over and not current are history already.
        $schema->exec("UPDATE {$sessions} SET status = 'closed', closed_at = COALESCE(closed_at, NOW()) WHERE is_current = 0 AND status = 'open' AND ends_on < CURDATE()");

        // No foreign keys to classes or subjects on purpose: history must outlive them.
        $schema->exec("CREATE TABLE IF NOT EXISTS {$schema->table('session_class_subjects')} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            school_id BIGINT UNSIGNED NOT NULL,
            session_id BIGINT UNSIGNED NOT NULL,
            class_id BIGINT UNSIGNED NOT NULL,
            class_name VARCHAR(80) NOT NULL,
            subject_id BIGINT UNSIGNED NOT NULL,
            subject_name VARCHAR(120) NOT NULL,
            teacher_id BIGINT UNSIGNED NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uq_{$p}scs_unique (session_id, class_id, subject_id),
            KEY idx_{$p}scs_school (school_id, session_id, class_id),
            CONSTRAINT fk_{$p}scs_school FOREIGN KEY (school_id) REFERENCES {$schema->table('schools')} (id) ON DELETE CASCADE,
            CONSTRAINT fk_{$p}scs_session FOREIGN KEY (session_id) REFERENCES {$sessions} (id) ON DELETE CASCADE
        ) {$o}");
    }

    public function down(Schema $schema): void
    {
        $schema->exec('DROP TABLE IF EXISTS ' . $schema->table('session_class_subjects'));
        $schema->exec('ALTER TABLE ' . $schema->table('academic_sessions') . ' DROP COLUMN status, DROP COLUMN closed_at');
    }
};
