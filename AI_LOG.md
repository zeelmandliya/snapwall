# AI Log

**Tool used:** Claude. Entries 1 to 6 are real interactions from planning and building this project. **Before you submit:** read each entry, make sure you can explain it, and add your own prompts and any bugs you hit when you first run the code (entry 7 is reserved for that). You are expected to explain every part of the submission in the demo.

## 1. Planning: analyse the brief and propose a stack
**Prompt:** Attached the assignment PDF. "I want to make my project in PHP, only connect the database if necessary, list me that, and list which backend language I can use. Then analyse the document and generate a plan, structure and layout phase by phase."
**Result:** A comparison of database vs JSON files (concurrency, consent records, queue), a backend language table, 8 questions to confirm, a 10-phase plan, folder structure and wireframes.
**My decision:** SQLite, plain PHP, email + name + PIN + cookie, polling, 10 s per photo, 5 MB / 3 types / 5 files, admin screen, free host.

## 2. AI mistake: moderation flow contradicted the brief
**What the AI proposed:** A photo status flow `pending -> approved -> played`, where an admin approves photos first.
**How it was noticed:** When writing the schema, the status flow was re-read against the requirement "as soon as an upload completes, the photo plays". Approve-first adds a delay and breaks that sentence.
**Fix:** Photos are auto-approved on upload and the admin can **remove** them afterwards. Schema status is now only `approved | removed` with a `removed_by` column. Recorded as assumption A8.

## 3. AI mistake: overclaimed that MySQL is a one-line switch
**What the AI said:** "PDO lets you switch by changing one connection string."
**How it was noticed:** While writing `schema.sql` it uses `AUTOINCREMENT`, `PRAGMA` and SQLite-specific timestamps, which MySQL does not accept. PDO only unifies the API, not the SQL dialect.
**Fix:** The `.env` DB_DRIVER setting was dropped, the claim removed, and ASSUMPTIONS A22 says a MySQL move needs a schema port.

## 4. Design catch: polling only at the end of a slide delays new photos
**Problem found in design:** If the screen asks for the next photo only when the 10 s timer ends, a photo uploaded right after a slide starts waits almost 10 s, which is not "as soon as the upload completes".
**Fix:** Added a cheap `api/status.php` that the screen polls every 4 s. If new photos are waiting and the current slide is not itself a new one, the screen advances immediately (assumption A9).

## 5. Uncertain claim flagged: free hosting
**Prompt:** "8. free host."
**What the AI did:** Said it had **not verified** current InfinityFree/Render terms, warned that shared hosts often lack SQLite and that free container disks reset, and kept local running as the safe baseline.
**What to do:** Check the real terms yourself before deploying and update A23.

## 6. Build prompt
**Prompt:** "Start the work on the project and make the files. At the end give all the updates inside a zip file. Name it simple and modern."
**Result:** This repository ("Snapwall"). Hardening choices made in the code: re-encoding every upload with GD, random filenames, files outside the web root, SQL-level lockout counter, `BEGIN IMMEDIATE` queue pop, CSRF on every POST, a test that uploads a JPEG with PHP code appended and checks the code is gone.
**Limit:** PHP was not available in the AI's sandbox, so the code and tests were **not executed** before delivery.

## 7. Your first run (fill this in)
Run `php tests/run.php` and the manual plan. Note here every failure or bug you find, how you noticed it, and how the AI (or you) fixed it. This is the most valuable part of the log.

## 8. UI refresh and admin settings
**Prompt:** "Improve the UI of the website and a lot of settings too."
**Result:** New stylesheet (accent colours, dark mode, cards, drag-and-drop upload with previews and per-photo remove), admin tabs (Photos, Visitors, Settings), and a `Settings` class with a validated, database-backed settings page.
**Decisions to be ready to explain:** why settings live in the database instead of `.env` (change at runtime), why the screen receives its config with every slide (no TV reload), why every value is clamped on the server (never trust the form), and why the page warns about php.ini limits (the setting cannot raise PHP's own limit).
**Limit:** again not executed by the AI. Run `php tests/run.php` (it now has a Settings section) and the new manual tests 20 to 29.

## 9. Neutral redesign and role-based sign-in
**Prompt:** "Redesign this whole website in neutral theme. During login, if I add visitor details it should redirect to the visitor side, and if I enter admin details it should redirect to the admin panel."
**Result:** One sign-in page that decides by email (`ADMIN_EMAIL`) whether to check the admin password or the visitor PIN. `admin.php` no longer has its own login form and redirects to sign-in when not an admin. New neutral stylesheet and split-layout sign-in page.
**Security points to explain:** one role per session, session id regenerated at login, admin lockout after 5 wrong tries, the admin email cannot be registered as a visitor because the admin branch runs first, same generic error text for both roles.
**Limit:** not executed by the AI. Run `php tests/run.php` (new "Admin sign-in" section) and manual tests 30 to 36.

## 10. Explicit "Create account"
**Prompt:** "Create account has to be added."
**What was wrong in the AI's earlier design:** the single form silently created an account when an unknown email signed in. A mistyped email would create a second account and the visitor would lose their earlier photos, which is a real flaw rather than a style choice.
**Fix:** `VisitorService::enter()` was split into `register()` and `login()`. Only `register.php` creates accounts (PIN entered twice, duplicate email refused, admin email reserved, closable from Settings). Tests were rewritten to match, including "sign-in never creates an account".

## 11. Screen shows everyone's photos; timer for photos
**Prompt:** "The screen should show all the photos shared by every visitor and also timer can be added for photos."
**Ambiguity noticed:** both sentences can be read two ways. "All photos" could mean the rotation already covers everyone (it did) or that they are visible together; "timer" could mean a visible countdown or a duration chosen per photo. Rather than guess one, the AI implemented both readings in a way the admin can switch (layout setting, countdown setting, visitor-choice setting) and recorded the interpretation in A42 and A45.
**Design points to explain:** thumbnails generated lazily and written with a temp file plus `rename` so two requests cannot read a half-written file; the wall computes its grid from the photo count and screen shape so everything fits; per-photo seconds are validated twice (when stored and when played) so lowering the admin maximum also applies to old photos; existing databases are upgraded by a guarded `ALTER TABLE`.
**Limit:** not executed by the AI. Run `php tests/run.php` ("Photo timers and gallery" section) and manual tests 42 to 50.

