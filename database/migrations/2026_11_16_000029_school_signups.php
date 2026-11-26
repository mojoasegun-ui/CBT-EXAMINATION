<?php
declare(strict_types=1);

use ExamCore\Core\Database\Migration;
use ExamCore\Core\Database\Schema;

/**
 * Self-service school sign-up. A visitor fills in the "Get started" form; nothing is created yet except one row here, holding
 * their details and a hash of the chosen password. Only when they confirm the emailed link does the platform create the school
 * and its administrator. The token is stored as a hash, works once and expires, so spam sign-ups never become schools.
 */
return new class extends Migration {
    public function up(Schema $schema): void
    {
        $p = $schema->prefix();
        $o = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';
        $schema->exec("CREATE TABLE IF NOT EXISTS {$schema->table('school_signups')} (
            id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            token_hash CHAR(64) NOT NULL,
            school_name VARCHAR(160) NOT NULL,
            slug VARCHAR(60) NOT NULL,
            state VARCHAR(60) NULL,
            admin_name VARCHAR(120) NOT NULL,
            email VARCHAR(190) NOT NULL,
            phone VARCHAR(30) NULL,
            password_hash VARCHAR(255) NOT NULL,
            ip VARCHAR(45) NULL,
            created_at DATETIME NOT NULL,
            expires_at DATETIME NOT NULL,
            verified_at DATETIME NULL,
            school_id BIGINT UNSIGNED NULL,
            PRIMARY KEY (id),
            UNIQUE KEY uq_{$p}signups_token (token_hash),
            KEY idx_{$p}signups_email (email, created_at),
            KEY idx_{$p}signups_ip (ip, created_at),
            KEY idx_{$p}signups_expiry (expires_at),
            KEY idx_{$p}signups_slug (slug)
        ) {$o}");
    }

    public function down(Schema $schema): void
    {
        $schema->exec('DROP TABLE IF EXISTS ' . $schema->table('school_signups'));
    }
};
