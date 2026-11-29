<?php
declare(strict_types=1);

use ExamCore\Core\Database\Migration;
use ExamCore\Core\Database\Schema;

/**
 * Answer-key paper tests: a teacher gives the class a printed paper of their own (e.g. past questions) and types only the
 * correct letters. Behind the scenes each answer number is a hidden placeholder question ("key_only"), so scanning, marking,
 * results and report cards work exactly as for any paper exam. Placeholders never appear in the bank, in exams built from
 * the bank, or in practice.
 */
return new class extends Migration {
    public function up(Schema $schema): void
    {
        $p = $schema->prefix();
        $schema->addColumnIfMissing('bank_questions', 'key_only', 'TINYINT(1) NOT NULL DEFAULT 0');
        $schema->addIndexIfMissing('bank_questions', "idx_{$p}bank_key_only", 'school_id, key_only, subject');
    }

    public function down(Schema $schema): void
    {
        $p = $schema->prefix();
        if ($schema->indexExists('bank_questions', "idx_{$p}bank_key_only")) {
            $schema->exec('ALTER TABLE ' . $schema->table('bank_questions') . " DROP INDEX idx_{$p}bank_key_only");
        }
        if ($schema->columnExists('bank_questions', 'key_only')) {
            $schema->exec('ALTER TABLE ' . $schema->table('bank_questions') . ' DROP COLUMN key_only');
        }
    }
};
