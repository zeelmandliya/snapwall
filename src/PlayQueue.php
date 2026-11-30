<?php
declare(strict_types=1);

/**
 * What the screen plays next.
 *  1. just-uploaded photos (priority 0), oldest first
 *  2. a returning visitor's earlier photos (priority 1)
 *  3. otherwise the photo that has waited longest since it was last shown
 */
final class PlayQueue
{
    /** How many brand-new photos are waiting. The screen polls this so new uploads do not wait for the current slide. */
    public static function newWaiting(): int
    {
        return (int) Database::pdo()->query(
            "SELECT COUNT(*) FROM play_queue q JOIN photos p ON p.id = q.photo_id
             WHERE q.played_at IS NULL AND q.priority = 0 AND p.status = 'approved'"
        )->fetchColumn();
    }

    /** @return array{id:int,url:string,name:string,kind:string}|null */
    public static function next(): ?array
    {
        $pdo = Database::pdo();
        // IMMEDIATE takes the write lock up front, so two screens can never pop the same queue row.
        $pdo->exec('BEGIN IMMEDIATE');
        try {
            $row = $pdo->query(
                "SELECT q.id AS qid, q.priority, p.id, p.filename, p.duration_seconds, v.name
                 FROM play_queue q
                 JOIN photos p ON p.id = q.photo_id
                 JOIN visitors v ON v.id = p.visitor_id
                 WHERE q.played_at IS NULL AND p.status = 'approved'
                 ORDER BY q.priority ASC, q.id ASC LIMIT 1"
            )->fetch();

            if ($row) {
                $pdo->prepare('UPDATE play_queue SET played_at = ? WHERE id = ?')->execute([now(), $row['qid']]);
                $kind = ((int) $row['priority'] === 0) ? 'new' : 'welcome_back';
            } else {
                $order = Settings::bool('shuffle') ? 'RANDOM()' : 'p.last_shown_at ASC, p.id ASC';   // NULL (never shown) sorts first
                $row = $pdo->query(
                    "SELECT p.id, p.filename, p.duration_seconds, v.name
                     FROM photos p JOIN visitors v ON v.id = p.visitor_id
                     WHERE p.status = 'approved'
                     ORDER BY " . $order . " LIMIT 1"
                )->fetch();
                $kind = 'archive';
            }

            if (!$row) {
                $pdo->exec('COMMIT');
                return null;
            }

            $pdo->prepare('UPDATE photos SET display_count = display_count + 1, last_shown_at = ? WHERE id = ?')
                ->execute([now(), $row['id']]);
            $pdo->exec('COMMIT');
        } catch (Throwable $e) {
            $pdo->exec('ROLLBACK');
            throw $e;
        }

        // Seconds on screen: the visitor's own choice if allowed, otherwise the screen default.
        $seconds = Settings::int('slide_seconds');
        if (Settings::bool('allow_duration') && $row['duration_seconds'] !== null) {
            $seconds = max(3, min((int) $row['duration_seconds'], Settings::int('max_photo_seconds')));
        }

        return [
            'id'      => (int) $row['id'],
            'url'     => 'media.php?f=' . substr($row['filename'], 0, -4),
            'name'    => $row['name'],
            'kind'    => $kind,
            'seconds' => $seconds,
        ];
    }
}
