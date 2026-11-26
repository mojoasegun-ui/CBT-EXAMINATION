<?php
declare(strict_types=1);

use ExamCore\Core\Database\Migration;
use ExamCore\Core\Database\Schema;

/**
 * Promotion works as draft, review, apply. Each student's decision (promote, repeat or graduate) is saved here as a draft
 * for the current session; nothing moves until the school applies the batch, and an applied batch can be reversed while the
 * session is still open. One decision per student per session.
 */
return new class extends Migration {
    public function up(Schema $schema): void
    {
        $p = $schema->prefix();
        $o = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
        $schema->exec("CREATE TABLE IF NOT EXISTS {$schema->table('promotion_decisions')} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            school_id BIGINT UNSIGNED NOT NULL,
            session_id BIGINT UNSIGNED NOT NULL,
            student_id BIGINT UNSIGNED NOT NULL,
            from_class_id BIGINT UNSIGNED NOT NULL,
            decision ENUM('promote','repeat','graduate') NOT NULL,
            to_class_id BIGINT UNSIGNED NULL,
            average DECIMAL(5,2) NULL,
            decided_by BIGINT UNSIGNED NULL,
            decided_at DATETIME NOT NULL,
            applied_at DATETIME NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uq_{$p}promotion_student (session_id, student_id),
            KEY idx_{$p}promotion_class (school_id, session_id, from_class_id),
            KEY idx_{$p}promotion_pending (school_id, session_id, applied_at),
            CONSTRAINT fk_{$p}promotion_school FOREIGN KEY (school_id) REFERENCES {$schema->table('schools')} (id) ON DELETE CASCADE,
            CONSTRAINT fk_{$p}promotion_session FOREIGN KEY (session_id) REFERENCES {$schema->table('academic_sessions')} (id) ON DELETE CASCADE
        ) {$o}");
    }

    public function down(Schema $schema): void
    {
        $schema->exec('DROP TABLE IF EXISTS ' . $schema->table('promotion_decisions'));
    }
};
