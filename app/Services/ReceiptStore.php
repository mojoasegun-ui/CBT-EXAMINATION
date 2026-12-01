<?php
declare(strict_types=1);

namespace ExamCore\Services;

/**
 * Payment receipt pictures, kept outside the public folder (they show account numbers): storage/payments/{school}/.
 * Only real PNG/JPEG/WebP images up to 3 MB are accepted (type read from the bytes, not the name).
 */
final class ReceiptStore
{
    private const TYPES = [IMAGETYPE_PNG => 'png', IMAGETYPE_JPEG => 'jpg', IMAGETYPE_WEBP => 'webp'];
    private const MAX_BYTES = 3_145_728;

    public function __construct(private readonly string $root)
    {
    }

    /** @param array{tmp_name:string, size:int} $file @return array{path:?string, error:?string} path relative to storage/payments */
    public function store(int $schoolId, array $file): array
    {
        if ((int) $file['size'] > self::MAX_BYTES) {
            return ['path' => null, 'error' => 'The receipt picture must be 3 MB or smaller.'];
        }
        $info = @getimagesize($file['tmp_name']);
        $ext = is_array($info) ? (self::TYPES[$info[2]] ?? null) : null;
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        if ($ext === null || !in_array($mime, ['image/png', 'image/jpeg', 'image/webp'], true)) {
            return ['path' => null, 'error' => 'Upload a screenshot or photo of the receipt (PNG, JPG or WebP).'];
        }
        $dir = $this->root . '/' . $schoolId;
        if (!is_dir($dir) && !mkdir($dir, 0750, true) && !is_dir($dir)) {
            return ['path' => null, 'error' => 'The receipt could not be saved.'];
        }
        $name = $schoolId . '/receipt-' . bin2hex(random_bytes(10)) . '.' . $ext;
        if (!move_uploaded_file($file['tmp_name'], $this->root . '/' . $name)) {
            return ['path' => null, 'error' => 'The receipt could not be saved.'];
        }
        return ['path' => $name, 'error' => null];
    }

    /** Absolute file of a stored receipt, or null (rejects anything outside the folder). */
    public function file(?string $path): ?string
    {
        if ($path === null || !preg_match('#^\d+/receipt-[a-f0-9]{20}\.(png|jpg|webp)$#', $path)) {
            return null;
        }
        $file = $this->root . '/' . $path;
        return is_file($file) ? $file : null;
    }

    public static function mime(string $file): string
    {
        return ['png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp'][pathinfo($file, PATHINFO_EXTENSION)] ?? 'application/octet-stream';
    }
}
