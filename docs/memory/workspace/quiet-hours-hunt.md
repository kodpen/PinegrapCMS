---
name: quiet-hours-hunt
description: Bug hunt of quiet hours (2026-12-17): what was fixed (zone, send-time hold, a broken zone name), what read clean, what was left
module: quiet_hours
---

## What was fixed?
- A person whose zone is one `DateTimeZone::listIdentifiers()` leaves out (Etc/Greenwich, the pick list's Dublin; Etc/GMT offsets) had quiet hours and a status's ends counted in the site's zone. Both now read `pg_timezone_person()` (`includes/fn/core.php`): any name PHP knows, else the site's, else UTC (`quiet-hours.md`).
- A Workspace push that came due inside the range (queued a minute before it with the chat delay, a late queue run, a retry) woke the device. The queue now asks the range when a `ws` row is due and moves it to the end (`workspace-push-delay.md`).
- `pg_quiet_hours_left()` threw on PHP 8 for a zone name with a NUL byte; it now counts it as UTC, as an unknown name.

## What read clean?
- The rule: start quiet, end not, a range over midnight, an end at 00:00, start equal to end, days off with a range over midnight, the hour the clock skips and the hour it repeats (Europe/Berlin, America/Santiago's midnight jump), the 8-day look ahead.
- The writers: panel action and `POST /workspace/quiet-hours` both through `pg_quiet_hours_save_check()` (own profile, team member, HH:MM, one empty time refused); the dry run; `GET /auth/me` reads only the caller's own.
- Requeue on save, `ws_inbox_send_again()`, the pending list's hold (`quiet-hours-push-pending.md`), the call ring held (`calls-comforts.md`), the brief's `quiet_left`.

## What was left?
- A change of the person's zone or working days does not retime pushes already waiting; a push held too long still goes at its old time.

## Which PR?
- The quiet hours hunt PR (see `git log --grep 'quiet hours'`).
