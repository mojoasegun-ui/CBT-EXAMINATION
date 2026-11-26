<?php
declare(strict_types=1);

namespace ExamCore\Support;

/** Reads config/modules.php: the list of every school module, for the sidebar and the "coming soon" pages. */
final class ModuleCatalog
{
    /** @var array<string, list<array<string, mixed>>>|null */
    private static ?array $groups = null;

    /** @return array<string, list<array<string, mixed>>> */
    public static function groups(): array
    {
        return self::$groups ??= (static function (): array {
            $file = dirname(__DIR__, 2) . '/config/modules.php';
            $groups = is_file($file) ? require $file : [];
            return is_array($groups) ? $groups : [];
        })();
    }

    /** @return array<string, mixed>|null */
    public static function find(string $key): ?array
    {
        foreach (self::groups() as $group => $modules) {
            foreach ($modules as $module) {
                if ($module['key'] === $key) {
                    return $module + ['group' => $group];
                }
            }
        }
        return null;
    }

    /** Sidebar rows for the school administrator: [href, icon, label, soon]. Modules not built yet open their own "coming soon" page. @return array<string, list<array{0: string, 1: string, 2: string, 3: bool}>> */
    public static function adminNav(): array
    {
        $nav = [];
        foreach (self::groups() as $group => $modules) {
            foreach ($modules as $module) {
                $live = ($module['path'] ?? null) !== null;
                $nav[$group][] = [$live ? (string) $module['path'] : '/school/modules/' . $module['key'], (string) $module['icon'], (string) $module['label'], !$live];
            }
        }
        return $nav;
    }

    public static function liveCount(): int
    {
        return count(array_filter(array_merge(...array_values(self::groups())), static fn (array $m): bool => ($m['path'] ?? null) !== null));
    }

    public static function totalCount(): int
    {
        return count(array_merge(...array_values(self::groups())));
    }
}
