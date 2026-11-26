<?php
declare(strict_types=1);

namespace ExamCore\Core;

/**
 * A tiny file cache for data that changes rarely and is expensive to work out on slow shared hosting (for example the list of
 * practice subjects). Each entry is one JSON file written atomically; a broken or old file is simply recomputed.
 */
final class FileCache
{
    public function __construct(private readonly string $directory)
    {
    }

    /**
     * @template T
     * @param callable(): T $compute
     * @return T
     */
    public function remember(string $key, int $seconds, callable $compute): mixed
    {
        $file = $this->directory . '/cache-' . hash('sha256', $key) . '.json';
        $raw = @file_get_contents($file);
        if (is_string($raw)) {
            $entry = json_decode($raw, true);
            if (is_array($entry) && ($entry['expires'] ?? 0) > time() && array_key_exists('value', $entry)) {
                return $entry['value'];
            }
        }
        $value = $compute();
        if (is_dir($this->directory) || @mkdir($this->directory, 0755, true)) {
            $tmp = $file . '.' . bin2hex(random_bytes(4)) . '.tmp';
            if (@file_put_contents($tmp, json_encode(['expires' => time() + $seconds, 'value' => $value], JSON_UNESCAPED_SLASHES)) !== false) {
                @rename($tmp, $file);
            }
            @unlink($tmp);
        }
        return $value;
    }

    /** Forget every cached entry (for example after the practice catalogue changes). */
    public function flush(): int
    {
        $n = 0;
        foreach (glob($this->directory . '/cache-*.json') ?: [] as $file) {
            $n += @unlink($file) ? 1 : 0;
        }
        return $n;
    }
}
