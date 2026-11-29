<?php
declare(strict_types=1);

use ExamCore\Core\Database\Migration;
use ExamCore\Core\Database\Schema;

/**
 * Exam rules a school admin sets (School settings > Exam rules): whether teachers' exams need the admin's approval before
 * students see them, and whether teachers' questions need review. An exam waiting for approval stays a draft with the
 * request recorded on it; the admin approves (it is published) or declines with a note.
 */
return new class extends Migration {
    public function up(Schema $schema): void
    {
        $schema->addColumnIfMissing('schools', 'exam_rules', 'TEXT NULL');
        $schema->addColumnIfMissing('school_exams', 'approval_requested_at', 'DATETIME NULL');
        $schema->addColumnIfMissing('school_exams', 'approval_requested_by', 'BIGINT UNSIGNED NULL');
        $schema->addColumnIfMissing('school_exams', 'approval_note', 'VARCHAR(255) NULL');
        $p = $schema->prefix();
        $schema->addIndexIfMissing('school_exams', "idx_{$p}sexams_approval", 'school_id, approval_requested_at');
    }

    public function down(Schema $schema): void
    {
        $p = $schema->prefix();
        if ($schema->indexExists('school_exams', "idx_{$p}sexams_approval")) {
            $schema->exec('ALTER TABLE ' . $schema->table('school_exams') . " DROP INDEX idx_{$p}sexams_approval");
        }
        foreach (['approval_note', 'approval_requested_by', 'approval_requested_at'] as $column) {
            if ($schema->columnExists('school_exams', $column)) {
                $schema->exec('ALTER TABLE ' . $schema->table('school_exams') . ' DROP COLUMN ' . $column);
            }
        }
        if ($schema->columnExists('schools', 'exam_rules')) {
            $schema->exec('ALTER TABLE ' . $schema->table('schools') . ' DROP COLUMN exam_rules');
        }
    }
};
