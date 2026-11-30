# Architecture

## Stack and why

| Choice | Reason |
|---|---|
| **Plain PHP 8.1+** | Requested; runs on almost any host; small folder structure that is easy to explain in a demo. No framework hides how requests work. |
| **SQLite via PDO** | Identifying visitors, replaying a visitor's photos, consent records and a play queue are relational questions. One file, no server, no secrets. WAL mode lets the TV read while phones write. |
| **GD** | Ships with PHP. Used to decode and re-encode every upload. |
| **Polling (4 s)** | Works with any PHP host. Server-Sent Events would hold a PHP worker open per screen. |
| **Vanilla JS** | Only two small scripts: upload (drag and drop, previews, progress) and the slideshow. |
| **Settings table** | Admin choices live in the database, not in `.env`, so they can change at runtime without editing files. Each slide response carries the display settings, so the TV updates live. |

## Request flow

```mermaid
flowchart LR
  Phone[Visitor phone] -->|sign in| Index[index.php]
  Phone -->|photos + consent| Upload[api/upload.php]
  Upload --> Val[UploadValidator<br/>size, finfo, getimagesize]
  Val --> Photo[PhotoService<br/>GD re-encode, random name]
  Photo --> Disk[(storage/uploads)]
  Photo --> DB[(SQLite)]
  Upload --> Q[enqueueBatch<br/>new = 0, replays = 1]
  Q --> DB
  TV[TV browser<br/>display.php] -->|every 4 s| Status[api/status.php]
  TV -->|next slide| Next[api/next.php]
  Next --> PQ[PlayQueue::next]
  PQ --> DB
  TV -->|strip / wall| Gal[api/photos.php]
  Gal --> DB
  TV -->|image or thumbnail| Media[media.php]
  Media --> Disk
```

## Data model

```mermaid
erDiagram
  visitors ||--o{ photos : uploads
  visitors ||--o{ consents : gives
  visitors ||--o{ remember_tokens : has
  photos   ||--o{ play_queue : queued_as
  visitors {
    int id PK
    text name
    text email UK
    text pin_hash
    int failed_attempts
    text locked_until
  }
  photos {
    int id PK
    int visitor_id FK
    text filename UK
    text status "approved or removed"
    text removed_by
    int display_count
    text last_shown_at
    int duration_seconds "visitor timer, NULL = default"
    text uploaded_at
  }
  consents {
    int id PK
    int visitor_id FK
    text text_version
    text ip_hash
    text agreed_at
  }
  remember_tokens {
    int id PK
    int visitor_id FK
    text token_hash UK
    text expires_at
  }
  play_queue {
    int id PK
    int photo_id FK
    int priority "0 new, 1 replay"
    text played_at
  }
  settings {
    text name PK
    text value
  }
  admin_throttle {
    text ip_hash PK
    int attempts
    text locked_until
  }
```

Foreign keys cascade, so deleting a visitor removes their photos, consents, tokens and queue rows.

## Who goes where

```mermaid
flowchart TD
  S[Sign-in page: email + PIN or password] --> Q{email = ADMIN_EMAIL?}
  Q -->|yes| A{password correct and not locked?}
  A -->|yes| P[Admin panel]
  A -->|no| E[Generic error, attempt counted]
  Q -->|no| V{PIN correct, or new visitor with a name?}
  V -->|yes| U[Upload page]
  V -->|no| E
```

## What plays next

```mermaid
flowchart TD
  A[next.php called] --> B{unplayed queue rows?}
  B -->|yes| C[lowest priority, then oldest]
  C --> D{priority}
  D -->|0| E[kind: new]
  D -->|1| F[kind: welcome_back]
  B -->|no| G[photo shown longest ago]
  G --> H[kind: archive]
```

## Security layers on upload

1. Session required, CSRF header checked, consent box required.
2. Count, rate (per hour) and size limits.
3. `finfo` real MIME type, `getimagesize`, pixel cap.
4. GD decode and re-encode (drops EXIF and hidden payloads).
5. Random filename; file stored outside `public/`; served only by `media.php` for active photos.

## Folder layout

```
public/    web root: pages, api/, assets/, media.php
src/       Env, Database, Settings, Admin, Csrf, VisitorService, UploadValidator, PhotoService, PlayQueue, helpers
database/  schema.sql (+ the .sqlite file at runtime, git-ignored)
storage/   uploads (git-ignored)
scripts/   init_db.php, cleanup.php
tests/     run.php, concurrent_worker.php, MANUAL_TEST_PLAN.md
```
