<?php
declare(strict_types=1);

/**
 * Settings the admin can change in the browser. Order of precedence:
 * saved value (settings table) > .env value > built-in default.
 */
final class Settings
{
    private static ?array $cache = null;

    public static function defs(): array
    {
        return [
            'event_title'  => ['group' => 'Event', 'label' => 'Event name', 'type' => 'text', 'max' => 40, 'default' => 'Snapwall',
                               'hint' => 'Shown in the header of every page.'],
            'welcome_text' => ['group' => 'Event', 'label' => 'Welcome headline', 'type' => 'text', 'max' => 80, 'default' => 'Put your photo on the big screen.',
                               'hint' => 'The headline on the sign-in page.'],
            'accent'       => ['group' => 'Event', 'label' => 'Accent colour', 'type' => 'select', 'default' => 'graphite',
                               'options' => ['graphite' => 'Graphite', 'slate' => 'Slate', 'stone' => 'Stone', 'forest' => 'Forest']],

            'registration_open' => ['group' => 'Event', 'label' => 'Allow new accounts', 'type' => 'bool', 'default' => true,
                                    'hint' => 'Untick to close sign-ups. Existing visitors can still sign in.'],

            'uploads_open'     => ['group' => 'Uploads', 'label' => 'Accept new uploads', 'type' => 'bool', 'default' => true,
                                   'hint' => 'Untick to pause uploads. Photos already queued keep playing.'],
            'max_file_mb'      => ['group' => 'Uploads', 'label' => 'Largest photo (MB)', 'type' => 'int', 'min' => 1, 'max' => 20, 'default' => Env::int('MAX_FILE_MB', 5)],
            'max_files'        => ['group' => 'Uploads', 'label' => 'Photos per upload', 'type' => 'int', 'min' => 1, 'max' => 10, 'default' => Env::int('MAX_FILES_PER_UPLOAD', 5)],
            'uploads_per_hour' => ['group' => 'Uploads', 'label' => 'Photos per visitor per hour', 'type' => 'int', 'min' => 1, 'max' => 500, 'default' => Env::int('UPLOADS_PER_HOUR', 30),
                                   'hint' => 'Stops one person flooding the screen.'],
            'allow_duration'   => ['group' => 'Uploads', 'label' => 'Let visitors choose how long their photos show', 'type' => 'bool', 'default' => true,
                                   'hint' => 'Adds a "Show for" choice to the upload page.'],
            'max_photo_seconds' => ['group' => 'Uploads', 'label' => 'Longest time a visitor can pick (seconds)', 'type' => 'int', 'min' => 5, 'max' => 120, 'default' => 30],

            'slide_seconds' => ['group' => 'Screen', 'label' => 'Seconds per photo', 'type' => 'int', 'min' => 3, 'max' => 120, 'default' => Env::int('SLIDE_SECONDS', 10)],
            'layout'        => ['group' => 'Screen', 'label' => 'Screen layout', 'type' => 'select', 'default' => 'slideshow',
                                'options' => ['slideshow' => 'Slideshow only', 'strip' => 'Slideshow with a strip of everyone\'s photos', 'wall' => 'Photo wall of everyone\'s photos, current photo on top'],
                                'hint' => 'Strip and wall show the photos of every visitor on the screen at once.'],
            'gallery_size'  => ['group' => 'Screen', 'label' => 'Photos shown in the strip or wall', 'type' => 'int', 'min' => 6, 'max' => 200, 'default' => 48,
                                'hint' => 'Newest first.'],
            'show_timer'    => ['group' => 'Screen', 'label' => 'Show a countdown timer for each photo', 'type' => 'bool', 'default' => true],
            'transition'    => ['group' => 'Screen', 'label' => 'Transition', 'type' => 'select', 'default' => 'fade',
                                'options' => ['fade' => 'Fade', 'slide' => 'Slide in', 'zoom' => 'Zoom in']],
            'fit'           => ['group' => 'Screen', 'label' => 'Photo size', 'type' => 'select', 'default' => 'contain',
                                'options' => ['contain' => 'Show the whole photo', 'cover' => 'Fill the screen (crops edges)']],
            'background'    => ['group' => 'Screen', 'label' => 'Background', 'type' => 'select', 'default' => 'blur',
                                'options' => ['blur' => 'Blurred copy of the photo', 'dark' => 'Plain dark']],
            'screen_message' => ['group' => 'Screen', 'label' => 'Message on the screen', 'type' => 'text', 'max' => 80, 'default' => '',
                                 'hint' => 'Optional, for example "Thanks for coming!". Leave empty to hide.'],
            'shuffle'       => ['group' => 'Screen', 'label' => 'Shuffle the idle rotation', 'type' => 'bool', 'default' => false,
                                'hint' => 'Off: photos that waited longest play first. On: random order.'],
            'replay_limit'  => ['group' => 'Screen', 'label' => 'Earlier photos replayed for returning visitors', 'type' => 'int', 'min' => 0, 'max' => 50, 'default' => Env::int('REPLAY_LIMIT', 10),
                                'hint' => '0 turns the replay off.'],

            'retention_days' => ['group' => 'Privacy', 'label' => 'Delete photos after (days)', 'type' => 'int', 'min' => 1, 'max' => 365, 'default' => Env::int('RETENTION_DAYS', 30),
                                 'hint' => 'Shown to visitors in the privacy notice.'],
        ];
    }

    public static function all(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }
        $stored = [];
        try {
            foreach (Database::pdo()->query('SELECT name, value FROM settings') as $row) {
                $stored[$row['name']] = $row['value'];
            }
        } catch (Throwable $e) {
            // settings table unreadable: fall back to defaults rather than breaking the site
        }
        $out = [];
        foreach (self::defs() as $name => $d) {
            if (array_key_exists($name, $stored)) {
                $out[$name] = match ($d['type']) {
                    'bool'  => $stored[$name] === '1',
                    'int'   => (int) $stored[$name],
                    default => (string) $stored[$name],
                };
            } else {
                $out[$name] = $d['default'];
            }
        }
        return self::$cache = $out;
    }

    public static function int(string $name): int { return (int) (self::all()[$name] ?? 0); }
    public static function bool(string $name): bool { return (bool) (self::all()[$name] ?? false); }
    public static function str(string $name): string { return (string) (self::all()[$name] ?? ''); }

    /** The part of the settings the TV page needs. Sent with every slide so changes apply without reloading the TV. */
    public static function displayConfig(): array
    {
        $a = self::all();
        return [
            'slide_seconds'  => (int) $a['slide_seconds'],
            'transition'     => (string) $a['transition'],
            'fit'            => (string) $a['fit'],
            'background'     => (string) $a['background'],
            'show_timer'     => (bool) $a['show_timer'],
            'layout'         => (string) $a['layout'],
            'gallery_size'   => (int) $a['gallery_size'],
            'screen_message' => (string) $a['screen_message'],
        ];
    }

    /** Save the whole settings form. Every value is validated and clamped; unticked checkboxes become false. */
    public static function save(array $input): void
    {
        $values = [];
        foreach (self::defs() as $name => $d) {
            $raw = $d['type'] === 'bool' ? (isset($input[$name]) ? '1' : '0') : ($input[$name] ?? null);
            $values[$name] = self::normalize($d, $raw);
        }
        self::write($values);
    }

    /** Change a single setting (used by tests and scripts). */
    public static function set(string $name, mixed $raw): void
    {
        $defs = self::defs();
        if (!isset($defs[$name])) {
            throw new InvalidArgumentException("Unknown setting $name");
        }
        self::write([$name => self::normalize($defs[$name], $raw)]);
    }

    public static function reset(): void
    {
        Database::pdo()->exec('DELETE FROM settings');
        self::$cache = null;
    }

    private static function write(array $values): void
    {
        $pdo = Database::pdo();
        $st = $pdo->prepare('INSERT INTO settings (name, value) VALUES (?, ?) ON CONFLICT(name) DO UPDATE SET value = excluded.value');
        $pdo->beginTransaction();
        try {
            foreach ($values as $name => $value) {
                $st->execute([$name, $value]);
            }
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        self::$cache = null;
    }

    private static function normalize(array $d, mixed $raw): string
    {
        switch ($d['type']) {
            case 'bool':
                return ($raw === '1' || $raw === 1 || $raw === true) ? '1' : '0';
            case 'int':
                $n = is_numeric($raw) ? (int) $raw : (int) $d['default'];
                return (string) max($d['min'], min($d['max'], $n));
            case 'select':
                $r = (string) $raw;
                return array_key_exists($r, $d['options']) ? $r : (string) $d['default'];
            default:
                $t = preg_replace('/[\x00-\x1F\x7F]/u', '', (string) $raw) ?? '';
                $t = trim(preg_replace('/\s+/u', ' ', $t) ?? '');
                return mb_substr($t, 0, (int) $d['max']);
        }
    }
}
