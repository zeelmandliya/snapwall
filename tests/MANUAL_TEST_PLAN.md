# Manual test plan

Run `php tests/run.php` first (automated). Then work through this browser checklist and fill in the Result column (Pass / Fail + note). Keep the date and browser you used.

Setup: start the server (see README), open `/display.php` on one window and `/` on another (or a phone).

| # | Steps | Expected | Result |
|---|---|---|---|
| 1 | Open `/`, click Create an account, enter name, new email, PIN 1234 twice | Redirected to the sign-in page with "Account created" and the email pre-filled; signing in then lands on the upload page, "Hi <name>" | |
| 2 | Sign out, sign in at `/` with the same email + PIN | Signed in as the same person ("Welcome back" once they have photos) | |
| 3 | Sign in with wrong PIN 5 times, then the right PIN | Generic error each time; then "Too many wrong PINs" message even with the right PIN | |
| 4 | Upload a valid JPG with consent ticked | Success message; photo appears on the screen within ~4 s with no name or caption on it | |
| 5 | Try to upload without ticking consent | Blocked in the browser; sending the request without consent is rejected by the server (422) | |
| 6 | Choose a 6 MB image | Marked red, upload blocked | |
| 7 | Rename a `.txt` or `.php` file to `.jpg` and upload | Rejected: "Only JPG, PNG or WebP" | |
| 8 | Choose 6 files | "Choose up to 5 photos at a time" | |
| 9 | Upload 5 photos at once | All 5 play in order on the screen | |
| 10 | Sign in as a returning visitor with earlier photos, upload one | New photo first, then the earlier photos ("Welcome back, <name>") | |
| 11 | Two phones upload at the same moment | Both uploads succeed; all photos play; none lost | |
| 12 | Screen with no photos (fresh DB) | "No photos yet" with the join URL | |
| 13 | `My photos` > Delete one photo | Gone from the screen and the file is removed from `storage/uploads` | |
| 14 | `My photos` > Delete my account | Signed out; photos gone; same email can register again | |
| 15 | Sign in at `/` with ADMIN_EMAIL and the default password `change-me` | Refused with a message to set ADMIN_PASSWORD | |
| 16 | Set ADMIN_PASSWORD in `.env`, sign in at `/` with ADMIN_EMAIL and that password | Lands on the admin panel; Remove on a photo works | |
| 17 | Open `media.php?f=<32 hex of a removed photo>` | 404 | |
| 18 | Try to open `/storage/uploads/` or `/../.env` via the browser | Not reachable (outside the web root) | |
| 19 | Turn off the network on the TV browser for 20 s, then on | Screen keeps the current slide and resumes | |
| 20 | Admin > Settings: change seconds per photo to 5 and transition to Zoom, save (TV stays open) | Within one slide the TV uses 5 s and the zoom effect, no reload | |
| 21 | Settings: untick "Accept new uploads", save, reload the phone upload page | Upload page shows "Uploads are paused"; a direct POST to `api/upload.php` returns 403 | |
| 22 | Settings: set largest photo to 1 MB, save, pick a 2 MB photo | Marked red on the phone and refused by the server | |
| 23 | Settings: set a message on the screen | Message appears at the top of the screen | |
| 24 | Settings: tick shuffle with several photos and empty queue | Idle rotation plays in random order | |
| 25 | Settings: type 9999 into a number field, save | Value is clamped to the maximum shown next to the field | |
| 26 | Settings: set largest photo above your php.ini `upload_max_filesize` | Red warning appears under Uploads | |
| 27 | Settings: change accent colour and event name | Header and buttons on visitor pages use the new colour and name | |
| 28 | Admin > Visitors: delete a visitor | Their photos disappear from the screen and the list | |
| 29 | Phone with dark mode on | Visitor pages are dark and readable | |
| 30 | Sign in at `/` with a visitor email, PIN and name | Lands on the upload page (visitor side), not the admin panel | |
| 31 | While signed out, open `/admin.php` directly | Redirected to the sign-in page | |
| 32 | While signed in as a visitor, open `/admin.php` | Redirected to the sign-in page; no admin access | |
| 33 | Enter the admin email with 5 wrong passwords, then the right one | Generic error each time, then "Too many attempts" even with the right password | |
| 34 | Signed in as admin, open `/` | Redirected straight to the admin panel | |
| 35 | Admin panel > Sign out | Back on the sign-in page; `/admin.php` redirects away | |
| 36 | Look at all pages in light and dark mode | Neutral grey and graphite theme, text readable in both | |
| 37 | Create account with two different PINs | "The two PINs do not match." No account created | |
| 38 | Create account with an email that already exists | "An account with this email already exists. Sign in instead." | |
| 39 | Sign in at `/` with an email that has no account | Generic "Email or PIN is not right." and no account is created | |
| 40 | Create account with the admin email | "That email address is reserved." | |
| 41 | Admin > Settings: untick "Allow new accounts", save, open `/register.php` | "New accounts are closed" notice; "Create account" link gone from the header; existing visitors can still sign in | |
| 42 | Upload three photos from two different visitors, then wait with an empty queue | The idle rotation shows every photo from both visitors, not only the latest | |
| 43 | Admin > Settings > Screen layout: Strip, save | Within a slide the screen shows a strip of everyone's photos; the playing one is highlighted and scrolls into view | |
| 44 | Screen layout: Wall, save, with 10+ photos | All photos fit on the screen as a grid; the playing photo appears large on top | |
| 45 | Upload with "Show each photo for" = 20 seconds | The countdown on the screen starts at 20 and the photo stays 20 seconds | |
| 46 | Upload with "Screen default" | Countdown starts at the default seconds from Settings | |
| 47 | Settings: untick the countdown | The number disappears; the thin progress bar remains | |
| 48 | Settings: set the longest pick to 10 s, then upload with 30 | Server limits it: the photo plays 10 s (the dropdown only offers up to 10) | |
| 49 | Settings: untick "Let visitors choose how long their photos show" | Dropdown disappears from the upload page; all photos use the default | |
| 50 | Delete a photo in My photos while the wall is showing | It leaves the wall within about 15 seconds | |

