<?php
declare(strict_types=1);

use ExamCore\Core\Database\Migration;
use ExamCore\Core\Database\Schema;

/**
 * Term lifecycle: every term is planned, active or closed (closed terms lock results and scores), a term can carry the
 * date the next term begins, and a school keeps its holidays. The database itself also refuses a second "current" term or
 * session for the same school, so two pages can never disagree about what term it is.
 */
return new class extends Migration {
    public function up(Schema $schema): void
    {
        $p = $schema->prefix();
        $o = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
        $terms = $schema->table('terms');
        $sessions = $schema->table('academic_sessions');

        $schema->addColumnIfMissing('terms', 'status', "ENUM('planned','active','closed') NOT NULL DEFAULT 'planned'");
        $schema->addColumnIfMissing('terms', 'closed_at', 'DATETIME NULL');
        $schema->addColumnIfMissing('terms', 'closed_by', 'BIGINT UNSIGNED NULL');
        $schema->addColumnIfMissing('terms', 'next_term_begins_on', 'DATE NULL');

        // Existing data: the current term is active; a past term that is no longer current is closed.
        $schema->exec("UPDATE {$terms} SET status = 'active' WHERE is_current = 1 AND status = 'planned'");
        $schema->exec("UPDATE {$terms} SET status = 'closed', closed_at = COALESCE(frozen_at, NOW()) WHERE is_current = 0 AND status = 'planned' AND ends_on IS NOT NULL AND ends_on < CURDATE()");

        // Look-ups by date and by school/session stay fast as schools grow.
        $schema->addIndexIfMissing('terms', "idx_{$p}terms_dates", 'school_id, starts_on, ends_on');
        $schema->addIndexIfMissing('terms', "idx_{$p}terms_session", 'school_id, session_id, position');
        $schema->addIndexIfMissing('academic_sessions', "idx_{$p}sessions_school", 'school_id, starts_on');

        // One current term and one current session per school, enforced by the database. NULL is allowed many times, 1 only once.
        foreach ([[$terms, 'terms', 'current_flag'], [$sessions, 'academic_sessions', 'current_flag']] as [$table, $short, $column]) {
            try {
                if (!$schema->columnExists($short, $column)) {
                    $schema->exec("ALTER TABLE {$table} ADD COLUMN {$column} TINYINT GENERATED ALWAYS AS (IF(is_current = 1, 1, NULL)) VIRTUAL");
                }
                if (!$schema->indexExists($short, "uq_{$p}{$short}_one_current")) {
                    $schema->exec("ALTER TABLE {$table} ADD UNIQUE KEY uq_{$p}{$short}_one_current (school_id, {$column})");
                }
            } catch (Throwable) {
                // Older engines without generated columns: the application still keeps one current term inside a transaction.
            }
        }

        $schema->exec("CREATE TABLE IF NOT EXISTS {$schema->table('school_holidays')} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            school_id BIGINT UNSIGNED NOT NULL,
            term_id BIGINT UNSIGNED NULL,
            name VARCHAR(80) NOT NULL,
            starts_on DATE NOT NULL,
            ends_on DATE NOT NULL,
            created_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            KEY idx_{$p}holidays_school (school_id, starts_on),
            KEY idx_{$p}holidays_term (term_id),
            CONSTRAINT fk_{$p}holidays_school FOREIGN KEY (school_id) REFERENCES {$schema->table('schools')} (id) ON DELETE CASCADE,
            CONSTRAINT fk_{$p}holidays_term FOREIGN KEY (term_id) REFERENCES {$terms} (id) ON DELETE SET NULL
        ) {$o}");
    }

    public function down(Schema $schema): void
    {
        $schema->exec('DROP TABLE IF EXISTS ' . $schema->table('school_holidays'));
        $p = $schema->prefix();
        foreach ([['terms', 'terms'], ['academic_sessions', 'academic_sessions']] as [$short]) {
            try {
                $schema->exec('ALTER TABLE ' . $schema->table($short) . " DROP INDEX uq_{$p}{$short}_one_current");
                $schema->exec('ALTER TABLE ' . $schema->table($short) . ' DROP COLUMN current_flag');
            } catch (Throwable) {
            }
        }
        $schema->exec('ALTER TABLE ' . $schema->table('terms') . ' DROP COLUMN status, DROP COLUMN closed_at, DROP COLUMN closed_by, DROP COLUMN next_term_begins_on');
    }
};
