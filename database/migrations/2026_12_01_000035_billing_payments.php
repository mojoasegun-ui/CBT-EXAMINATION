<?php
declare(strict_types=1);

use ExamCore\Core\Database\Migration;
use ExamCore\Core\Database\Schema;

/**
 * Billing by bank transfer, verified by the platform owner: a school says "I have paid" (amount, date, sender, optional
 * receipt picture); the owner checks the bank and approves (the plan is activated or extended for a term) or rejects with
 * a reason. schools.suspend_reason = 'payment' marks a school locked for non-payment (its admin can still open Billing);
 * schools.billing_reminded remembers the last "your plan ends in N days" reminder sent.
 */
return new class extends Migration {
    public function up(Schema $schema): void
    {
        $p = $schema->prefix();
        $schema->exec("CREATE TABLE IF NOT EXISTS {$schema->table('payments')} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            school_id BIGINT UNSIGNED NOT NULL,
            plan_id BIGINT UNSIGNED NOT NULL,
            reference VARCHAR(24) NOT NULL,
            method VARCHAR(12) NOT NULL DEFAULT 'transfer',
            students INT UNSIGNED NOT NULL,
            amount_kobo BIGINT UNSIGNED NOT NULL,
            payer_name VARCHAR(120) NULL,
            paid_on DATE NULL,
            note VARCHAR(255) NULL,
            proof_path VARCHAR(255) NULL,
            status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
            period_start DATE NULL,
            period_end DATE NULL,
            submitted_by BIGINT UNSIGNED NULL,
            submitted_at DATETIME NOT NULL,
            reviewed_by BIGINT UNSIGNED NULL,
            reviewed_at DATETIME NULL,
            review_note VARCHAR(255) NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uq_{$p}payments_reference (reference),
            KEY idx_{$p}payments_school (school_id, submitted_at),
            KEY idx_{$p}payments_status (status, submitted_at),
            CONSTRAINT fk_{$p}payments_school FOREIGN KEY (school_id) REFERENCES {$schema->table('schools')} (id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $schema->addColumnIfMissing('schools', 'suspend_reason', 'VARCHAR(20) NULL');
        $schema->addColumnIfMissing('schools', 'billing_reminded', 'VARCHAR(10) NULL');
    }

    public function down(Schema $schema): void
    {
        $schema->exec('DROP TABLE IF EXISTS ' . $schema->table('payments'));
        foreach (['billing_reminded', 'suspend_reason'] as $column) {
            if ($schema->columnExists('schools', $column)) {
                $schema->exec('ALTER TABLE ' . $schema->table('schools') . ' DROP COLUMN ' . $column);
            }
        }
    }
};
