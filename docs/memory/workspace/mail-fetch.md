---
name: mail-fetch
description: Reading Workspace mailboxes over IMAP (ws_mail_fetch(), inline in job.php): what is searched, the UID position, held mail, limits, after-fetch, what the box records, the System status tile
---

## Who reads a mailbox, and when?
- `job.php` on every tick (G2c2, no switch): while the module is on and an `enabled` `imap` box has a `host`, it loads `mail_fetch.php`, calls `ws_mail_fetch_run(20)`, then `pg_cron_ran('workspace_mail_job')`.
- Catalogue `workspace_mail_job`: `inline => true`, `dispatch => false` (no switch, not in the rotation; Operations alerts always expect it). `workspace_mail_job.php` (`ws_mail_fetch_run(40)`) is for a cron line of its own.
- `ws_mail_fetch_run()` reads boxes not read in the last `WS_MAIL_FETCH_EVERY` (60) s, longest waiting first, while a whole box budget (15 s) still fits.
- `mail_fetch.php` is loaded by those two and Check e-mail's `ws_mail_check_run()` (`mail-check.md`), with the IMAP client (`mail-imap-client.md`).

## What does System status show?
- Tile "Incoming E-mail" (not scored; while a box with a server is on), `ws_mail_fetch_health()`: red when `last_error` is set (not `too_large`); yellow for `too_large` or no good read (`ok_at`, else `created_at`) for an hour; a row per box with `ws_mail_error_text()`.

## What does one read do?
- `GET_LOCK('pg_ws_mail_<id>', 0)`: a second reader answers `locked` and skips the box.
- Signs in, SELECTs the box's folder (only it: Spam/Junk are never read).
- `ws_mail_fetch_plan()`: a first read, or UIDVALIDITY changed, searches `UNDELETED SINCE` the day before `created_at` (before `ok_at` after a renumbering); else `UNDELETED UID <last_uid+1>:*`, read or not. `\Deleted` mail not yet expunged is never read (#13744). `ws_mail_fetch_candidates()` drops what is not past the position ("UID n:*" also answers the newest mail) and keeps 100.
- Headers first: `UID FETCH (UID RFC822.SIZE BODY.PEEK[HEADER.FIELDS (MESSAGE-ID FROM)])`; `ws_mail_fetch_step()` decides each: a known Message-ID (`ws_mail_hash()` in `ws_mail_items`) is not downloaded but still marked or moved; over 25 MB stays untouched (`too_large`); a sender held earlier in the run is held without a download; up to 25, while `WS_MAIL_FETCH_KEEP` (3) s are left, go with `BODY.PEEK[]` into `ws_mail_ingest()`.
- A bounce report the address's `mail_bounces` row already holds (same returned message and kind) is taken without a second record (`ws_mail_fetch_bounce_known()`, #13744: re-read behind a held mail, a soft one blocked the address).
- `ws_mail_fetch_outcome()`: stored, duplicate, loop and other refusals are taken; `held` is left as it is; `no_channel` / `not_saved` end the run with that error (the box itself is wrong).
- Taken mail is marked `\Seen` or moved to `settings.move_folder` (`after_fetch`), one command at the end (`ws_mail_fetch_after()`); a refused move is the run's `move_folder` error, after the Sent folder (#13744; it passed silently before).
- Then, when switched on and time is left, the box's Sent folder in the same session (`mail-sent-folder.md`).

## Where does the position stop?
- `ws_mail_fetch_cursor()`: `last_uid` moves over a row of finished UIDs only; a held or not reached mail keeps it before that mail. A fresh position starts before the first candidate, or at UIDNEXT − 1 when the date search found nothing.
- No UIDNEXT and nothing found: no position stored (`ws_mail_fetch_position_known()`).
- Written even when the run fails; taken mail not yet marked counts as not reached (`ws_mail_fetch_unmarked()`, `mail-imap-hunt.md`).

## What does the box record?
- `checked_at` every run; `ok_at` and an empty `last_error` on success; else `last_error` = `code|server words` (`ws_mail_last_error()`), drawn on the Mailboxes card by `ws_mail_box_check_line()` (`mail-card.md`). A run that left a too-large mail succeeds with `too_large|`.

## Tests?
- `tests/workspace_mail_fetch_test.php`, `workspace_mail_imap_hunt_test.php`, `workspace_mail_fetch_hunt_test.php`. No server was reached.
