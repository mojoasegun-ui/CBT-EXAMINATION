<?php
declare(strict_types=1);

use ExamCore\Core\Database\Migration;
use ExamCore\Core\Database\Schema;

/**
 * Report card details typed by the form teacher, per student and term, next to the comments already kept in report_remarks:
 * behaviour / skills ratings (JSON, trait key => 1-5) and attendance (days present out of days the school opened).
 * The lists of traits, the template and the principal's signature live in the school's report_settings.
 */
return new class extends Migration {
    public function up(Schema $schema): void
    {
        $schema->addColumnIfMissing('report_remarks', 'ratings', 'TEXT NULL');
        $schema->addColumnIfMissing('report_remarks', 'days_present', 'SMALLINT UNSIGNED NULL');
        $schema->addColumnIfMissing('report_remarks', 'days_opened', 'SMALLINT UNSIGNED NULL');
    }

    public function down(Schema $schema): void
    {
        foreach (['days_opened', 'days_present', 'ratings'] as $column) {
            if ($schema->columnExists('report_remarks', $column)) {
                $schema->exec('ALTER TABLE ' . $schema->table('report_remarks') . ' DROP COLUMN ' . $column);
            }
        }
    }
};
