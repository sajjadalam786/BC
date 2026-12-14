<?php
declare(strict_types=1);

namespace App;

/**
 * Validates uploaded documents. Files are read from PHP's own temporary upload path and never moved or kept:
 * PHP deletes them when the request ends, so no upload is stored on the server.
 */
final class Upload
{
    private const ALLOWED = ['image/jpeg' => ['jpg', 'jpeg'], 'image/png' => ['png'], 'application/pdf' => ['pdf']];
    public const MAX_FILES = 3;
    public const MAX_BYTES = 5 * 1024 * 1024;

    /** @return array<array{path: string, mime: string}> */
    public static function files(string $field = 'files'): array
    {
        $f = $_FILES[$field] ?? null;
        if (!$f) {
            throw new UserError('Please choose at least one file.');
        }
        $names = (array) $f['name'];
        if (count($names) > self::MAX_FILES) {
            throw new UserError('Upload at most ' . self::MAX_FILES . ' files at a time.');
        }
        $out = [];
        foreach (array_keys($names) as $i) {
            $tmp = ((array) $f['tmp_name'])[$i];
            if (((array) $f['error'])[$i] !== UPLOAD_ERR_OK || !is_uploaded_file($tmp)) {
                throw new UserError('The upload failed. Please try again.');
            }
            if (((array) $f['size'])[$i] > self::MAX_BYTES) {
                throw new UserError('Each file must be 5 MB or smaller.');
            }
            $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($tmp);
            $ext = strtolower(pathinfo((string) $names[$i], PATHINFO_EXTENSION));
            if (!isset(self::ALLOWED[$mime]) || !in_array($ext, self::ALLOWED[$mime], true)) {
                throw new UserError('Only JPG, PNG or PDF files are accepted.');
            }
            $out[] = ['path' => $tmp, 'mime' => $mime];
        }
        return $out;
    }
}
