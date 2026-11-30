<?php
declare(strict_types=1);

final class UploadValidator
{
    public const ALLOWED    = ['image/jpeg', 'image/png', 'image/webp'];
    public const MAX_PIXELS = 40_000_000;   // guards against decompression bombs

    /** @return array{ok:bool,error?:string,mime?:string} */
    public static function validatePath(string $path, int $maxBytes): array
    {
        if (!is_file($path)) {
            return self::fail('File is missing.');
        }
        $size = filesize($path);
        if ($size === false || $size === 0) {
            return self::fail('File is empty.');
        }
        if ($size > $maxBytes) {
            return self::fail('File is larger than ' . round($maxBytes / 1048576, 1) . ' MB.');
        }

        // Real type from the file's bytes, never from the extension or the browser-supplied type.
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
        if (!in_array($mime, self::ALLOWED, true)) {
            return self::fail('Only JPG, PNG or WebP images are allowed.');
        }

        $info = @getimagesize($path);
        if ($info === false) {
            return self::fail('File is not a valid image.');
        }
        if ($info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > self::MAX_PIXELS) {
            return self::fail('Image dimensions are too large.');
        }
        return ['ok' => true, 'mime' => $mime];
    }

    /** Message for a PHP upload error code, or null when the upload itself succeeded. */
    public static function uploadError(int $code): ?string
    {
        return match ($code) {
            UPLOAD_ERR_OK => null,
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'File is larger than the server allows.',
            UPLOAD_ERR_PARTIAL => 'Upload was interrupted. Try again.',
            UPLOAD_ERR_NO_FILE => 'No file was chosen.',
            default => 'The server could not save the upload.',
        };
    }

    /** Turn the nested $_FILES['photos'] structure into a flat list and drop empty slots. */
    public static function normalize(array $files): array
    {
        if (!isset($files['name'])) {
            return [];
        }
        $out = [];
        if (!is_array($files['name'])) {
            $out[] = $files;
        } else {
            foreach (array_keys($files['name']) as $i) {
                $out[] = [
                    'name'     => $files['name'][$i],
                    'tmp_name' => $files['tmp_name'][$i],
                    'error'    => $files['error'][$i],
                    'size'     => $files['size'][$i],
                ];
            }
        }
        return array_values(array_filter($out, static fn ($f) => (int) $f['error'] !== UPLOAD_ERR_NO_FILE));
    }

    private static function fail(string $msg): array
    {
        return ['ok' => false, 'error' => $msg];
    }
}
