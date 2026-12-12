---
name: translations-hunt
description: Bug hunt of the Translations screen, the glossary, the translation update runs and the translations API (2026-12-12, PR #15135): what was fixed, what read clean, what was left
---

## What did the hunt cover?
- `translations.php`, `assets/js/translations.js`, `translations_action.php`, `includes/translate/activity.php`, the update and fallback moves of `jobs.php`, the glossary, and the updates and glossary routes of `includes/translate/api.php` with X-Dry-Run. The engines' own drivers were left out (`core/translate-engines-hunt.md`).

## What was fixed?
- The API's glossary save stored "apple" beside "Apple", or a term for one language beside the same term for every language; it now answers 409 `duplicate_term` as the Glossary tab refuses it (`api/translations-api-updates.md`).
- The Suspicious tile lacked `.pg-tr-chip-count`, so its count stayed after a row was saved or emptied (`translations-screen-editor-rows.md`).
- An update that failed as a whole (all its texts skipped) had no "Try again with the failed ones"; the retry now takes the skipped texts of a failed update, as the fallback does (`translations-screen-activity.md`).
- Following a Claude update, one request without an answer hid the progress card and told an error while the routine went on; `watchQueueJob()` now waits it out (20 s, up to eight in a row), as `runServerJob()` does.

## What read clean?
- `translations_action.php`: the JSON gate, the page-only user's three calls, `update` in turns, `automation`, `save` / `status` / `details`, the selection actions and `clear`; the glossary form's duplicate check and return view; the CSV guard.
- `countState()`, `bump()`, `countReviewAll()`, `countClear()`; the runBrowserJob and runServerJob loops; the glossary dialog's reopen; the tab address.
- `pg_tr_job_close_if_complete()`, `pg_tr_job_fail()` and `pg_tr_job_cancel()` announce once; the updates list cursor and filter; `updates.start` refusals and rehearsal.

## What was left?
- An Activity page past the last one (a stale `ap=` link) says "No update has been run for this language yet." while updates exist. Small, not fixed.
