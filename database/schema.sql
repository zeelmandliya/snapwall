-- Snapwall schema (SQLite). Foreign keys are enabled per connection in src/Database.php.
-- All timestamps are UTC, format "YYYY-MM-DD HH:MM:SS".

CREATE TABLE IF NOT EXISTS visitors (
  id              INTEGER PRIMARY KEY AUTOINCREMENT,
  name            TEXT    NOT NULL,                 -- caption shown on screen (not unique)
  email           TEXT    NOT NULL UNIQUE,          -- identifies a returning visitor
  pin_hash        TEXT    NOT NULL,                 -- password_hash() of the 4-digit PIN
  failed_attempts INTEGER NOT NULL DEFAULT 0,
  locked_until    TEXT,
  created_at      TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS remember_tokens (
  id         INTEGER PRIMARY KEY AUTOINCREMENT,
  visitor_id INTEGER NOT NULL REFERENCES visitors(id) ON DELETE CASCADE,
  token_hash TEXT    NOT NULL UNIQUE,               -- sha256 of the cookie value
  expires_at TEXT    NOT NULL
);

CREATE TABLE IF NOT EXISTS photos (
  id            INTEGER PRIMARY KEY AUTOINCREMENT,
  visitor_id    INTEGER NOT NULL REFERENCES visitors(id) ON DELETE CASCADE,
  filename      TEXT    NOT NULL UNIQUE,            -- random name, e.g. 3f2a....jpg
  original_name TEXT,
  mime          TEXT    NOT NULL,
  size_bytes    INTEGER NOT NULL,
  status        TEXT    NOT NULL DEFAULT 'approved' CHECK (status IN ('approved','removed')),
  removed_by    TEXT,                               -- visitor | admin | retention
  display_count INTEGER NOT NULL DEFAULT 0,
  last_shown_at TEXT,
  duration_seconds INTEGER,                          -- how long this photo plays; NULL = the screen default
  uploaded_at   TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS consents (
  id           INTEGER PRIMARY KEY AUTOINCREMENT,
  visitor_id   INTEGER NOT NULL REFERENCES visitors(id) ON DELETE CASCADE,
  text_version TEXT    NOT NULL,
  ip_hash      TEXT,
  agreed_at    TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- Slideshow queue. priority 0 = just uploaded, 1 = replay of a returning visitor's older photo
CREATE TABLE IF NOT EXISTS play_queue (
  id         INTEGER PRIMARY KEY AUTOINCREMENT,
  photo_id   INTEGER NOT NULL REFERENCES photos(id) ON DELETE CASCADE,
  priority   INTEGER NOT NULL,
  created_at TEXT    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  played_at  TEXT
);

CREATE INDEX IF NOT EXISTS idx_photos_visitor ON photos(visitor_id);
CREATE INDEX IF NOT EXISTS idx_photos_status  ON photos(status, last_shown_at);
CREATE INDEX IF NOT EXISTS idx_queue_pending  ON play_queue(played_at, priority, id);

-- Admin-editable settings. A row overrides the .env default; no row = default.
CREATE TABLE IF NOT EXISTS settings (
  name  TEXT PRIMARY KEY,
  value TEXT NOT NULL
);

-- Throttles wrong admin passwords per (hashed) IP address.
CREATE TABLE IF NOT EXISTS admin_throttle (
  ip_hash      TEXT PRIMARY KEY,
  attempts     INTEGER NOT NULL DEFAULT 0,
  locked_until TEXT
);
