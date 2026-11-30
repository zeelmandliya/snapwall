# Commit guide

The brief rewards regular, meaningful commits, so commit in these steps as you review each part (run `git init` first). Use your own name and commit as you actually work through it.

| Step | Add these | Message |
|---|---|---|
| 1 | `.gitignore`, `.env.example`, `README.md` (skeleton) | Initial repo with gitignore and env template |
| 2 | `ASSUMPTIONS.md`, `ARCHITECTURE.md` | Add assumptions and architecture draft |
| 3 | `database/schema.sql`, `src/Env.php`, `src/Database.php`, `src/bootstrap.php`, `src/helpers.php` | Add SQLite schema and PDO connection |
| 4 | `src/VisitorService.php`, `src/Csrf.php`, `public/index.php`, `public/logout.php`, `public/assets/css/` | Visitor sign-in, returning-visitor lookup, remember-me |
| 5 | `src/UploadValidator.php`, `src/PhotoService.php`, `public/upload.php`, `public/api/upload.php`, `public/assets/js/upload.js`, `public/.user.ini` | Secure upload with validation and size limits |
| 6 | `src/PlayQueue.php`, `public/display.php`, `public/media.php`, `public/api/next.php`, `public/api/status.php`, `public/assets/js/display.js` | Slideshow display with polling queue |
| 7 | `public/my-photos.php` | Replay earlier photos; visitors can delete their photos |
| 8 | `public/privacy.php`, `public/admin.php`, `scripts/` | Privacy notice, admin removal, retention cleanup |
| 9 | `tests/` | Add automated tests and manual test plan |
| 10 | `AI_LOG.md`, `Dockerfile`, `.dockerignore`, final `README.md` | Final docs and cleanup |

After each fix you make while testing, commit it separately with a message that says what broke.
