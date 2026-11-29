<?php
declare(strict_types=1);

namespace ExamCore\Services\Auth;

use ExamCore\Core\Database;
use ExamCore\Models\User;

/**
 * How long people stay signed in, set by the platform owner (Owner Console > System > Sign-in sessions), per group:
 *   keep - "Keep me signed in on this device" ticked: days the sign-in lasts, renewed by every visit (0 = not offered)
 *   idle - box not ticked: minutes without activity before signing out (also ends when the browser closes)
 * Stored as one platform setting; the defaults apply until the owner saves.
 */
final class SessionPolicy
{
    public const SETTING = 'session_policy';
    public const GROUPS = ['owner' => 'Owner Console', 'staff' => 'School staff (admins, teachers, reviewers)', 'student' => 'Students'];
    public const DEFAULTS = ['owner' => ['keep' => 1, 'idle' => 120], 'staff' => ['keep' => 30, 'idle' => 240], 'student' => ['keep' => 7, 'idle' => 120]];
    public const KEEP_OPTIONS = [0 => 'Off (sign in each time)', 1 => '1 day', 7 => '7 days', 14 => '14 days', 30 => '30 days', 90 => '90 days'];
    public const IDLE_OPTIONS = [30 => '30 minutes', 60 => '1 hour', 120 => '2 hours', 240 => '4 hours', 480 => '8 hours', 1440 => '24 hours'];
    public const MAX_KEEP_DAYS = 90;

    /** @var array<string, array{keep:int, idle:int}>|null */
    private ?array $cache = null;

    public function __construct(private readonly Database $database)
    {
    }

    public static function groupOf(?string $role): string
    {
        return match (true) {
            $role === User::ROLE_OWNER => 'owner',
            $role === User::ROLE_STUDENT => 'student',
            default => 'staff',
        };
    }

    /** @return array<string, array{keep:int, idle:int}> */
    public function all(): array
    {
        if ($this->cache !== null) {
            return $this->cache;
        }
        $saved = [];
        try {
            $st = $this->database->connection()->prepare('SELECT setting_value FROM ' . $this->database->tablePrefix() . 'platform_settings WHERE setting_key = ?');
            $st->execute([self::SETTING]);
            $saved = json_decode((string) $st->fetchColumn(), true);
        } catch (\PDOException) {
            // table not there yet: defaults
        }
        return $this->cache = self::clean(is_array($saved) ? $saved : []);
    }

    /** @return array{keep:int, idle:int} */
    public function forRole(?string $role): array
    {
        return $this->all()[self::groupOf($role)];
    }

    /** Only the offered choices are accepted; anything else falls back to the default. @return array<string, array{keep:int, idle:int}> */
    public static function clean(array $input): array
    {
        $out = [];
        foreach (self::DEFAULTS as $group => $default) {
            $keep = (int) ($input[$group]['keep'] ?? $default['keep']);
            $idle = (int) ($input[$group]['idle'] ?? $default['idle']);
            $out[$group] = [
                'keep' => array_key_exists($keep, self::KEEP_OPTIONS) ? $keep : $default['keep'],
                'idle' => array_key_exists($idle, self::IDLE_OPTIONS) ? $idle : $default['idle'],
            ];
        }
        return $out;
    }

    public function save(array $input, ?int $userId): void
    {
        $this->database->connection()->prepare('INSERT INTO ' . $this->database->tablePrefix() . 'platform_settings (setting_key, setting_value, updated_at, updated_by) VALUES (?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_at = VALUES(updated_at), updated_by = VALUES(updated_by)')
            ->execute([self::SETTING, json_encode(self::clean($input)), gmdate('Y-m-d H:i:s'), $userId]);
        $this->cache = null;
    }
}
