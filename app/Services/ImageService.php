<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\App;
use App\Core\Env;
use App\Core\Logger;

/**
 * Handles the one place an admin can put arbitrary bytes on the server: a plan
 * or service image upload.
 *
 * Security is deliberately strict: the browser's Content-Type is ignored, the
 * real MIME type is read with finfo, the extension is chosen from an allowlist,
 * the filename is random, and the file lands only under public_html/uploads.
 * SVG is not accepted because an SVG can carry script.
 */
final class ImageService
{
    /** @var array<string, string> mime => extension */
    private const ALLOWED = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/avif' => 'avif',
    ];

    private const FOLDERS = ['services', 'plans'];

    /**
     * @param array<string, mixed>|null $file one entry from $_FILES
     * @return array{path: ?string, error: string}
     */
    public function store(?array $file, string $folder): array
    {
        if ($file === null || $file === []) {
            return ['path' => null, 'error' => ''];
        }

        $folder = strtolower(trim($folder));
        if (!in_array($folder, self::FOLDERS, true)) {
            return ['path' => null, 'error' => 'That image folder is not available.'];
        }

        $error = (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE);

        if ($error === UPLOAD_ERR_NO_FILE) {
            return ['path' => null, 'error' => ''];
        }

        if ($error !== UPLOAD_ERR_OK) {
            return ['path' => null, 'error' => $this->uploadErrorMessage($error)];
        }

        $tmp = (string) ($file['tmp_name'] ?? '');
        if ($tmp === '' || !is_uploaded_file($tmp)) {
            return ['path' => null, 'error' => 'The image upload did not arrive correctly. Try again.'];
        }

        $maxBytes = $this->maxBytes();
        $size = (int) ($file['size'] ?? 0);

        if ($size <= 0 || $size > $maxBytes) {
            return [
                'path' => null,
                'error' => 'The image must be smaller than ' . $this->maxMegabytes() . ' MB.',
            ];
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = (string) $finfo->file($tmp);
        $extension = self::ALLOWED[$mime] ?? '';

        if ($extension === '') {
            return ['path' => null, 'error' => 'Use a JPEG, PNG, WEBP or AVIF image.'];
        }

        // A broken or disguised image is refused before it reaches the web root.
        if (@getimagesize($tmp) === false) {
            return ['path' => null, 'error' => 'That file is not a readable image.'];
        }

        $directory = App::instance()->publicPath('uploads/' . $folder);

        if (!is_dir($directory) && !@mkdir($directory, 0775, true) && !is_dir($directory)) {
            Logger::error('image_upload_directory_failed', ['directory' => $directory]);

            return ['path' => null, 'error' => 'The upload folder could not be created. Ask the host to allow writes to public_html/uploads.'];
        }

        $name = bin2hex(random_bytes(16)) . '.' . $extension;
        $target = $directory . '/' . $name;

        if (!@move_uploaded_file($tmp, $target)) {
            Logger::error('image_upload_move_failed', ['target' => $target]);

            return ['path' => null, 'error' => 'The image could not be saved. Try again.'];
        }

        @chmod($target, 0644);

        return ['path' => 'uploads/' . $folder . '/' . $name, 'error' => ''];
    }

    /** Remove a previously stored upload; anything outside uploads/ is ignored. */
    public function remove(?string $path): void
    {
        $path = ltrim(trim((string) $path), '/');

        if ($path === '' || !str_starts_with($path, 'uploads/') || str_contains($path, '..')) {
            return;
        }

        $file = App::instance()->publicPath($path);

        if (is_file($file)) {
            @unlink($file);
        }
    }

    private function maxBytes(): int
    {
        $megabytes = (int) Env::get('UPLOAD_MAX_MB', '5');

        return max(1, min(20, $megabytes)) * 1024 * 1024;
    }

    private function maxMegabytes(): int
    {
        return intdiv($this->maxBytes(), 1024 * 1024);
    }

    private function uploadErrorMessage(int $error): string
    {
        return match ($error) {
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'The image is larger than the server allows.',
            UPLOAD_ERR_PARTIAL => 'The image upload was interrupted. Try again.',
            UPLOAD_ERR_NO_TMP_DIR => 'The server has no temporary upload folder.',
            UPLOAD_ERR_CANT_WRITE => 'The server could not write the image to disk.',
            UPLOAD_ERR_EXTENSION => 'A server extension stopped the upload.',
            default => 'The image could not be uploaded.',
        };
    }
}
