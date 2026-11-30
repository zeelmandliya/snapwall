# Assumptions

Every gap in the brief and the choice made for it.

## Identity and accounts

| # | Gap | Choice and reason |
|---|---|---|
| A1 | How is a returning visitor identified? | **Email is the unique key.** Names are not unique (two people called Priya), so name is only used to greet the visitor. |
| A2 | How do we know it is really them? | A **4-digit PIN**, stored with `password_hash()`. Low friction on a phone at an event. |
| A3 | 4 digits is guessable (10,000 options) | **5 wrong PINs lock the account for 15 minutes.** The count is incremented in SQL so parallel guesses cannot dodge it. |
| A4 | Typing credentials every visit is annoying | A **remember-me cookie** (30 days, opt-out checkbox). Only a SHA-256 hash of the token is stored, so a leaked database cannot be used to sign in. Cookie is HttpOnly and SameSite=Lax. |
| A5 | Separate sign-up and sign-in? | **Separate pages.** `register.php` creates an account (name, email, PIN twice) and then sends the visitor to the sign-in page to sign in with it; `index.php` only signs in, and an unknown email gives the same generic error as a wrong PIN. Side effect: registering an email that already exists says so, so someone can learn whether an email has an account. Accepted for an event app with no sensitive data behind the email. |
| A6 | Email verification? | **Not done.** The email is only an identifier, never shown on screen and never mailed. |

## Display

| # | Gap | Choice and reason |
|---|---|---|
| A7 | "Specific duration" | **10 seconds per photo** (`SLIDE_SECONDS`, minimum 3). |
| A8 | "As soon as upload completes" | Moderation happens **after** display. Photos are approved automatically and the admin can remove them. Approve-first would delay playback, which the brief rules out. |
| A9 | PHP cannot push to the browser | The screen **polls** `api/status.php` every 4 seconds. If a new photo is waiting and a new photo is not already showing, it jumps to it. So a new photo appears within about 4 seconds, not after the current slide ends. |
| A10 | What plays when nothing is new? | Rotation through all photos, longest-unseen first. Empty state shows how to join. |
| A11 | Returning visitor's old photos | After the new photo, up to **10** earlier photos (`REPLAY_LIMIT`) are queued once, oldest first. |
| A12 | Several screens? | **One screen is assumed.** Two screens would split the queue between them (each photo plays on only one). |
| A13 | Is the screen URL secret? | No. It shows only what is meant to be public anyway. |

## Uploads

| # | Gap | Choice and reason |
|---|---|---|
| A14 | Limits | JPG, PNG, WebP. 5 MB each. 5 photos per upload. 30 photos per visitor per hour. Max 40 megapixels (decompression-bomb guard). |
| A15 | Type checking | Real type via `finfo` and `getimagesize`, never the extension or the browser's type. |
| A16 | Hidden data in photos | Every image is **decoded and re-saved as a new JPEG** (max 2560 px, EXIF orientation applied first). GPS/camera data and any code appended to a file are dropped. PNG transparency becomes white. |
| A17 | Where files live | Outside the web root (`storage/uploads`), served only by `media.php`, under random 32-hex names, only while the photo is active. |
| A18 | Simultaneous uploads | Random filenames cannot collide. SQLite runs in WAL mode with a 5 s busy timeout. A batch is queued in one transaction. The queue is popped inside `BEGIN IMMEDIATE`. Covered by the 6-process test. |

## Privacy and consent

| # | Gap | Choice and reason |
|---|---|---|
| A19 | Consent | A required checkbox on **every upload**, with the notice linked. Each agreement is stored (visitor, notice version, time, HMAC of IP). Server rejects uploads without it. |
| A20 | Retention and erasure | Photos auto-delete after **30 days** (lazy hourly cleanup, no cron needed). Visitors can delete single photos or the whole account (files erased, consent rows deleted with it). Admin can remove anything. |
| A21 | Photos of other people / minors | The notice tells visitors not to upload photos of people who have not agreed, and no photos of children. No automatic detection is attempted. |

## Hosting and tech

| # | Gap | Choice and reason |
|---|---|---|
| A22 | Database | **SQLite via PDO.** No server or credentials needed. The schema uses SQLite syntax (`AUTOINCREMENT`), so moving to MySQL would need a small schema port. It is not a one-line switch. |
| A23 | Free hosting | Not verified. Shared PHP hosts often lack SQLite or `gd`; free container hosts usually have a disk that resets on redeploy. A `Dockerfile` is included but untested. If no host works, the local run is the demo, which the brief allows ("if available"). |
| A24 | Admin | One organiser account: `ADMIN_EMAIL` + `ADMIN_PASSWORD` from `.env`. Admin sign-in is off until the password is changed from the placeholder. |
| A25 | Browsers | Current Chrome, Safari, Firefox, Edge. JavaScript required for upload. |

## Settings and interface

| # | Gap | Choice and reason |
|---|---|---|
| A26 | Where are options changed? | In the browser at Admin > Settings, saved in a `settings` table. Precedence: saved value > `.env` value > built-in default. `.env` keeps only secrets and defaults. |
| A27 | Bad settings values | Every value is validated on the server: numbers are clamped to a range, choices must be from a fixed list, text is cleaned and length-limited. Unticked checkboxes save as off. |
| A28 | Settings vs server limits | The upload size and count settings cannot exceed what PHP allows. The Settings page warns when `upload_max_filesize` or `post_max_size` in php.ini is lower than the chosen values. |
| A29 | Live changes | The screen receives the display settings with every slide, so changes apply on the next slide with no reload. Event name, colour and upload limits apply on the next page load. |
| A30 | Pausing uploads | Pausing blocks new uploads (page and API). Queued and existing photos keep playing. |
| A31 | Dark mode | Visitor and admin pages follow the device's light or dark setting. The screen is always dark. |
| A32 | Shuffle | Only affects the idle rotation. New uploads and replays keep their fixed order. Random order can repeat a photo back to back when few photos exist. |

## Sign-in and theme

| # | Gap | Choice and reason |
|---|---|---|
| A33 | How does the app tell a visitor from the admin? | One sign-in form. If the email equals `ADMIN_EMAIL` the password is checked as the admin password and the user goes to the admin panel; any other email follows the visitor flow (PIN) and goes to the upload page. The admin email can never be registered as a visitor. |
| A34 | Admin brute force | 5 wrong admin passwords lock admin sign-in for 15 minutes, counted per hashed IP address (`admin_throttle` table). Behind a shared proxy or NAT, people share that counter. |
| A35 | One role per session | Signing in as admin clears any visitor session and the reverse. `admin.php` redirects to the sign-in page unless the session is an admin session. |
| A36 | Admin email exposure | Anyone can learn which email is the organiser's by the different error text only if they guess it; the error is the same generic wording as for visitors. The email is not printed anywhere on the site. |
| A37 | Theme | Neutral greys with a graphite accent (slate, stone or forest selectable). The TV screen uses a near-black neutral background. Colour is kept for errors only. |

## Accounts

| # | Gap | Choice and reason |
|---|---|---|
| A38 | Accidental accounts | The first version created an account whenever an unknown email signed in, so a typo made a new account. Now accounts are created only on the Create account page. |
| A39 | Closing sign-ups | Admin > Settings > "Allow new accounts". When off, the Create account page and its nav link are hidden and the server refuses new accounts; existing visitors still sign in. |
| A40 | PIN typos | The PIN must be typed twice when creating an account, because there is no password reset (A6: no email is sent). A forgotten PIN means the admin deletes the visitor and the person registers again. |
| A41 | Reserved email | The `ADMIN_EMAIL` address cannot be registered as a visitor. |

## Screen: all photos and timers

| # | Gap | Choice and reason |
|---|---|---|
| A42 | "Show all photos of every visitor" | The idle rotation already covers every active photo, longest-waiting first. On top of that the admin can pick a layout: slideshow only, a thumbnail strip of everyone's photos, or a wall of everyone's photos with the playing photo large on top. Strip and wall show the newest N photos (default 48, max 200). The wall resizes its grid so all N fit on screen. |
| A43 | Which photos exist? | Only active photos. Photos deleted by their owner, removed by the admin, or older than the retention period (30 days by default) are gone from the screen too. |
| A44 | Thumbnails | The gallery uses 480 px copies so a wall of 200 photos stays light on the TV. They are made the first time they are requested (also for photos uploaded earlier), stored in `storage/uploads/thumbs/`, and deleted together with the photo. |
| A45 | "Timer for photos" | Read as: (a) a visible countdown for the photo that is playing, and (b) the brief's "specific duration" per photo. Visitors may pick 5 to 120 seconds on the upload page, never more than the admin maximum (default 30). A photo with no choice uses the screen default. The admin can switch the visitor choice off, which also ignores choices already stored. |
| A46 | Timer precision | The countdown is drawn in the browser from the time the slide started, so it can differ by a fraction of a second from the server. A "just uploaded" photo may start slightly after the previous slide because the screen polls every 4 seconds. |
| A47 | Old databases | A database created before this feature gets the new `duration_seconds` column automatically on the first request. |
| A48 | Names and join hint on the screen | The screen shows photos only: no "Shared by" caption and no "Add yours" hint. Visitor names and emails are never shown publicly, which the privacy notice and consent text now say. When no photo exists yet the screen still shows one line explaining where to join. |
