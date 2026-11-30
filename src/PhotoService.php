<?php
declare(strict_types=1);

final class PhotoService
{
    private const MAX_SIDE = 2560;

    public static function uploadDir(): string
    {
        $dir = Env::path('UPLOAD_DIR', 'storage/uploads');
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        return $dir;
    }

    public static function maxBytes(): int { return Settings::int('max_file_mb') * 1048576; }
    public static function maxFiles(): int { return Settings::int('max_files'); }
    public static function perHourLimit(): int { return Settings::int('uploads_per_hour'); }

    /**
     * Validate, re-encode and store one image. The stored file is a brand-new JPEG made by GD,
     * so EXIF/GPS data and anything hidden inside the original file is gone.
     * @return array{ok:bool,error?:string,id?:int,filename?:string}
     */
    public static function storeFromPath(int $visitorId, string $tmpPath, string $originalName, ?int $duration = null): array
    {
        $check = UploadValidator::validatePath($tmpPath, self::maxBytes());
        if (!$check['ok']) {
            return $check;
        }

        $img = self::load($tmpPath, $check['mime']);
        if ($img === null) {
            return ['ok' => false, 'error' => 'This image could not be processed.'];
        }
        $img = self::fixOrientation($img, $tmpPath, $check['mime']);
        $img = self::fitAndFlatten($img);

        $filename = bin2hex(random_bytes(16)) . '.jpg';          // never reuse the user's filename
        $dest = self::uploadDir() . '/' . $filename;
        if (!imagejpeg($img, $dest, 85)) {
            return ['ok' => false, 'error' => 'The server could not save the image.'];
        }

        try {
            $pdo = Database::pdo();
            $pdo->prepare(
                'INSERT INTO photos (visitor_id, filename, original_name, mime, size_bytes, status, uploaded_at, duration_seconds)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([
                $visitorId, $filename, mb_substr(basename($originalName), 0, 120),
                'image/jpeg', (int) filesize($dest), 'approved', now(), $duration,
            ]);
            return ['ok' => true, 'id' => (int) $pdo->lastInsertId(), 'filename' => $filename];
        } catch (Throwable $e) {
            @unlink($dest);   // no orphan files if the insert fails
            return ['ok' => false, 'error' => 'The server could not record the upload.'];
        }
    }

    /**
     * After a batch finishes: new photos jump the queue (priority 0), then up to REPLAY_LIMIT of the
     * same visitor's earlier photos follow (priority 1). One transaction, so the screen never sees half a batch.
     */
    public static function enqueueBatch(int $visitorId, array $newIds): void
    {
        if (!$newIds) {
            return;
        }
        $pdo = Database::pdo();
        $limit = max(0, Settings::int('replay_limit'));
        $pdo->beginTransaction();
        try {
            $ins = $pdo->prepare('INSERT INTO play_queue (photo_id, priority, created_at) VALUES (?, ?, ?)');
            foreach ($newIds as $id) {
                $ins->execute([$id, 0, now()]);
            }
            if ($limit > 0) {
                $marks = implode(',', array_fill(0, count($newIds), '?'));
                $st = $pdo->prepare(
                    "SELECT id FROM photos WHERE visitor_id = ? AND status = 'approved' AND id NOT IN ($marks)
                     ORDER BY uploaded_at DESC, id DESC LIMIT " . $limit
                );
                $st->execute(array_merge([$visitorId], $newIds));
                foreach (array_reverse($st->fetchAll(PDO::FETCH_COLUMN)) as $oldId) {
                    $ins->execute([$oldId, 1, now()]);
                }
            }
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }

    /** The seconds a visitor asked for, limited to what the admin allows. null = use the screen default. */
    public static function cleanDuration(mixed $raw): ?int
    {
        if (!Settings::bool('allow_duration') || !is_numeric($raw) || (int) $raw <= 0) {
            return null;
        }
        return max(3, min((int) $raw, Settings::int('max_photo_seconds')));
    }

    public static function thumbDir(): string
    {
        $dir = self::uploadDir() . '/thumbs';
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        return $dir;
    }

    /** Small copy (480 px) used by the gallery. Made on first request, so older photos get one too. */
    public static function ensureThumb(string $filename): ?string
    {
        $dest = self::thumbDir() . '/' . $filename;
        if (is_file($dest)) {
            return $dest;
        }
        $src = self::uploadDir() . '/' . $filename;
        if (!is_file($src) || !extension_loaded('gd')) {
            return null;
        }
        $img = @imagecreatefromjpeg($src);
        if (!$img instanceof GdImage) {
            return null;
        }
        $w = imagesx($img);
        $h = imagesy($img);
        $scale = min(1, 480 / max($w, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));
        $thumb = imagecreatetruecolor($nw, $nh);
        imagecopyresampled($thumb, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
        $tmp = $dest . '.' . bin2hex(random_bytes(4)) . '.tmp';   // write then rename, so two requests never read a half-written file
        if (!imagejpeg($thumb, $tmp, 78)) {
            return null;
        }
        rename($tmp, $dest);
        return $dest;
    }

    public static function deleteFiles(string $filename): void
    {
        @unlink(self::uploadDir() . '/' . $filename);
        @unlink(self::uploadDir() . '/thumbs/' . $filename);
    }

    public static function recentUploadCount(int $visitorId): int
    {
        $st = Database::pdo()->prepare('SELECT COUNT(*) FROM photos WHERE visitor_id = ? AND uploaded_at > ?');
        $st->execute([$visitorId, now(-3600)]);
        return (int) $st->fetchColumn();
    }

    public static function forVisitor(int $visitorId): array
    {
        $st = Database::pdo()->prepare(
            "SELECT * FROM photos WHERE visitor_id = ? AND status = 'approved' ORDER BY uploaded_at DESC, id DESC"
        );
        $st->execute([$visitorId]);
        return $st->fetchAll();
    }

    /** Remove a photo from the screen and delete its file. $ownerId limits the removal to that visitor's own photo. */
    public static function remove(int $photoId, string $by, ?int $ownerId = null): bool
    {
        $pdo = Database::pdo();
        $sql = "SELECT id, filename FROM photos WHERE id = ? AND status = 'approved'";
        $args = [$photoId];
        if ($ownerId !== null) {
            $sql .= ' AND visitor_id = ?';
            $args[] = $ownerId;
        }
        $st = $pdo->prepare($sql);
        $st->execute($args);
        $row = $st->fetch();
        if (!$row) {
            return false;
        }
        $pdo->prepare("UPDATE photos SET status = 'removed', removed_by = ? WHERE id = ?")->execute([$by, $photoId]);
        $pdo->prepare('DELETE FROM play_queue WHERE photo_id = ?')->execute([$photoId]);
        self::deleteFiles($row['filename']);
        return true;
    }

    public static function purgeVisitorFiles(int $visitorId): void
    {
        $st = Database::pdo()->prepare('SELECT filename FROM photos WHERE visitor_id = ?');
        $st->execute([$visitorId]);
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $f) {
            self::deleteFiles($f);
        }
    }

    /** Retention policy: delete photos older than $days. Returns how many were removed. */
    public static function cleanupExpired(int $days): int
    {
        $pdo = Database::pdo();
        $st = $pdo->prepare("SELECT id FROM photos WHERE status = 'approved' AND uploaded_at < ?");
        $st->execute([now(-$days * 86400)]);
        $count = 0;
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $id) {
            $count += self::remove((int) $id, 'retention') ? 1 : 0;
        }
        $pdo->prepare('DELETE FROM play_queue WHERE played_at IS NOT NULL AND played_at < ?')->execute([now(-86400)]);
        $pdo->prepare('DELETE FROM remember_tokens WHERE expires_at < ?')->execute([now()]);
        return $count;
    }

    /** Lazy cleanup (no cron needed on free hosts): runs at most once an hour, triggered by the display polling. */
    public static function runCleanupIfDue(): void
    {
        $marker = dirname(self::uploadDir()) . '/.last_cleanup';
        if (is_file($marker) && filemtime($marker) > time() - 3600) {
            return;
        }
        @touch($marker);
        self::cleanupExpired(Settings::int('retention_days'));
    }

    // ---------- image helpers ----------

    private static function load(string $path, string $mime): ?GdImage
    {
        if (!extension_loaded('gd')) {
            return null;
        }
        $img = match ($mime) {
            'image/jpeg' => @imagecreatefromjpeg($path),
            'image/png'  => @imagecreatefrompng($path),
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false,
            default      => false,
        };
        return $img instanceof GdImage ? $img : null;
    }

    private static function fixOrientation(GdImage $img, string $path, string $mime): GdImage
    {
        if ($mime !== 'image/jpeg' || !function_exists('exif_read_data')) {
            return $img;
        }
        $exif = @exif_read_data($path);
        $angle = match ($exif['Orientation'] ?? 1) {
            3 => 180, 6 => -90, 8 => 90, default => 0,
        };
        if ($angle === 0) {
            return $img;
        }
        $rotated = imagerotate($img, $angle, 0);
        return $rotated instanceof GdImage ? $rotated : $img;
    }

    /** Scale down very large photos and paint transparent PNGs onto white (JPEG has no alpha). */
    private static function fitAndFlatten(GdImage $img): GdImage
    {
        $w = imagesx($img);
        $h = imagesy($img);
        $scale = min(1, self::MAX_SIDE / max($w, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));
        $canvas = imagecreatetruecolor($nw, $nh);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        imagecopyresampled($canvas, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
        return $canvas;
    }
}
