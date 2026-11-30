# Snapwall

A visitor photo slideshow. Visitors sign in with an email and a 4-digit PIN, upload photos from their phone, and the photos play on a TV or computer screen as soon as the upload finishes. Returning visitors see their earlier photos replayed too.

**Local link:** http://localhost/demo/snapwall/public/index.php/
**Deployed link:** _add here if you deploy (see ASSUMPTIONS.md, A23)._

## Features


- **Create account page** (name, email, 4-digit PIN entered twice) and a sign-in page. Signing in never creates an account by accident; admins can close sign-ups in Settings
- **One sign-in page for everyone.** Visitor details (email + 4-digit PIN) go to the upload side; the organiser's details (`ADMIN_EMAIL` + `ADMIN_PASSWORD` from `.env`) go to the admin panel
- Returning visitors are recognised by email; the PIN proves it, a cookie remembers the device
- Up to 5 photos per upload, JPG/PNG/WebP, 5 MB each, validated by real file type and re-encoded
- Live screen at `/display.php` that picks up new uploads within a few seconds
- Returning visitors: new photo first, then their earlier photos
- Consent tick before every upload, public privacy notice, delete-my-photos and delete-my-account
- Admin area with three tabs: **Photos** (remove any photo), **Visitors** (delete a visitor and their photos), **Settings**
- Settings page: event name and accent colour, pause uploads, upload limits, seconds per photo, transition (fade, slide, zoom), fit or fill, background, a countdown on/off, a message on the screen, shuffle, replay limit, retention days. Screen changes apply live without reloading the TV.
- **Everyone's photos on the screen:** after new uploads and replays, the screen rotates through every visitor's photo (longest-waiting first). Optional layouts show them all at once: a thumbnail **strip** under the slideshow, or a full **photo wall** with the current photo on top
- **Timer for each photo:** a live countdown on the screen, and visitors can choose how long their own photos show (5 to 120 seconds, limited by the admin)
- Automatic deletion of old photos (30 days by default)
- Neutral grey and graphite theme (four muted accents), phone-friendly drag-and-drop upload with previews and progress bar, automatic dark mode

## Tech stack

PHP 8.1+ (plain, no framework), SQLite through PDO, GD for images, vanilla JavaScript. No Composer packages. See ARCHITECTURE.md for the reasons.

## Setup

Requirements: PHP 8.1 or newer with the extensions `pdo_sqlite`, `gd` (with JPEG, PNG and WebP support), `fileinfo`, and optionally `exif`.

```bash
cp .env.example .env          # then edit .env: set ADMIN_EMAIL, ADMIN_PASSWORD and APP_SECRET
php -d upload_max_filesize=6M -d post_max_size=32M -d max_file_uploads=10 \
    -S 0.0.0.0:8000 -t public
```

The database file is created automatically on the first request.

| Page | URL |
|---|---|
| Visitor sign-in and upload | http://localhost:8000/ |
| The screen (open on the TV, double-click for full screen) | http://localhost:8000/display.php |
| My photos | http://localhost:8000/my-photos.php |
| Admin | sign in at http://localhost:8000/ with ADMIN_EMAIL and ADMIN_PASSWORD |

To let phones reach it, run with `-S 0.0.0.0:8000` and open `http://<your-computer-ip>:8000/` on the phone (same Wi-Fi).

## Running with XAMPP (Apache)

1. Copy the `snapwall` folder to `C:\xampp\htdocs\snapwall`.
2. Copy `.env.example` to `.env` and set `ADMIN_PASSWORD` and `APP_SECRET`.
3. In `C:\xampp\php\php.ini` make sure these lines have no leading `;`: `extension=gd`, `extension=fileinfo`, `extension=pdo_sqlite`, `extension=exif`. Check `upload_max_filesize` is at least 6M and `post_max_size` at least 32M (XAMPP's defaults are higher). Restart Apache.
4. Start Apache in the XAMPP Control Panel (MySQL is not needed).
5. Open `http://localhost/snapwall/public/` and `http://localhost/snapwall/public/display.php`.

The `.htaccess` files in the project root and in `public/` block browsers from reading `.env`, the database and the uploads folder. Run the tests with `C:\xampp\php\php.exe tests\run.php`.

## Troubleshooting

**Page breaks right after creating an account, or on any upload?** That is the first time the app writes to the database. On macOS XAMPP the web server runs as a different user (`daemon`), so the `database` and `storage` folders **and the `.sqlite` files inside** must be writable: `chmod -R 777 database storage`.

Open `/public/check.php` (from the same computer) for a plain-text self-check: PHP extensions, writable folders, syntax of every file, and whether the database starts. It only answers requests from localhost; delete it before deploying. Set `APP_DEBUG=1` in `.env` to see PHP errors in the browser, and switch it back to 0 afterwards.

## Tests

```bash
php tests/run.php
```

Runs against a throwaway database in your temp folder. A manual test plan for the browser flows is in `tests/MANUAL_TEST_PLAN.md`.

## Configuration

`.env` holds the admin password, secret and the defaults. Everything else (slide duration, limits, retention, look of the screen) is changed in the browser at **Admin > Settings**; a saved value overrides the `.env` default.

## Docker (optional)

`docker build -t snapwall . && docker run -p 8080:80 -e ADMIN_PASSWORD=pick-one snapwall`. Free container hosts usually wipe the disk on redeploy, so photos and accounts would reset. See ASSUMPTIONS.md.

## Documents

ASSUMPTIONS.md, ARCHITECTURE.md, AI_LOG.md, `tests/`, `docs/COMMIT_GUIDE.md`
