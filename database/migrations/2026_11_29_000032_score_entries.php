<?php
declare(strict_types=1);

use ExamCore\Core\Database\Migration;
use ExamCore\Core\Database\Schema;

/**
 * Score sheet: marks typed by teachers (or imported from Excel) for assessments that were not written on the CBT,
 * e.g. a written 1st CA or a project. One score per student, term, subject and assessment column (the column key of
 * the school's scheme, or "ca"/"exam" for a school on the simple CA/Exam split). A column with CBT results is filled
 * from the CBT and is never overwritten by a typed score.
 */
return new class extends Migration {
    public function up(Schema $schema): void
    {
        $p = $schema->prefix();
        $schema->exec("CREATE TABLE IF NOT EXISTS {$schema->table('score_entries')} (
            school_id BIGINT UNSIGNED NOT NULL,
            term_id BIGINT UNSIGNED NOT NULL,
            student_id BIGINT UNSIGNED NOT NULL,
            subject VARCHAR(120) NOT NULL,
            component VARCHAR(20) NOT NULL,
            class_id BIGINT UNSIGNED NULL,
            score DECIMAL(5,1) NOT NULL,
            entered_by BIGINT UNSIGNED NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (term_id, student_id, subject, component),
            KEY idx_{$p}scores_school (school_id, term_id, class_id, subject),
            CONSTRAINT fk_{$p}scores_school FOREIGN KEY (school_id) REFERENCES {$schema->table('schools')} (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    }

    public function down(Schema $schema): void
    {
        $schema->exec('DROP TABLE IF EXISTS ' . $schema->table('score_entries'));
    }
};
