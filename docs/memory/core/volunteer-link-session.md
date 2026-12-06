---
name: volunteer-link-session
description: What a volunteer's signed link opened in a browser lets that session do, and how a new "Send sign-up link" ends it (#13882)
module: volunteer_programmes, volunteer_shifts
---

## What does an opened link leave in the session?
- `volunteer.php` with a valid `?v=&t=` calls `pg_volunteer_session_link_add()`: `$_SESSION['volunteer']['links']` maps the volunteer id to the link's issue stamp (`volunteers.link_issued_at`). The old stampless `$_SESSION['volunteer']['ids']` list is dropped and read nowhere.

## What does the session then do for the volunteer?
- Check in and out at a place's poster (`volunteer_check_in.php`, `core/volunteer-hours.md`), print their certificate (`volunteer_certificate.php?p=`, `core/volunteer-certificate.md`) and open their document files (`get_file.php`, `core/volunteer-document-file.md`). A signed-in member's own profiles count too, by account, not by session.

## When does it stop?
- As soon as the volunteer's live link is no longer the one opened: `pg_volunteer_session_live_ids()` (pure, `includes/fn/volunteer_shifts.php`) keeps an id only while its stamp equals `link_issued_at`, the link hash is not empty and the volunteer has not left. "Send sign-up link" in the profile drawer issues a new stamp, so a browser that opened the old link (a shared or borrowed phone) stops acting at once, without opening anything again.
- The check-in and certificate pages read the ids through `pg_volunteer_session_ids()` (`includes/fn/volunteer_programmes.php`, one query); `get_file.php` loads no `functions.php`, so its document query reads `link_issued_at`, `link_hash` and `state` and calls the pure rule itself.

## What was the symptom before?
- #13882: after "Send sign-up link" the old browser still checked the volunteer in at the poster, printed their certificate with name and approved hours, and opened their document files for the rest of the session, because the session held bare ids with nothing tying them to the token.
- Sessions from before the fix hold no stamps: such a browser opens the link once more.

Related: docs/memory/core/volunteer-signup.md, docs/memory/core/volunteer-hours.md
