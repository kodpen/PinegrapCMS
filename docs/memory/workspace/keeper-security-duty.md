---
name: keeper-security-duty
description: The Site keeper's ready duty "Watch security": the read_watch kinds sign_in_counts, file_integrity and update_state, what each tells and counts, what is never told, which scope it asks
---

## What does the duty look at?
- Five kinds of `read_watch` (`watch-reads.md`): the security alerts, the firewall's counts, `sign_in_counts`, `file_integrity`, `update_state`. Its text (`site_keeper_ready.php`) names them and ends with "Change nothing."
- Architect (2026-12-28): the watch ships every six hours, 180,000 of the shipped 300,000 tokens a day; every hour (1,080,000) is the person's choice, and the step "Permission" says it will not run every time.
- It tells and never loosens. The changes that tighten security (an emergency step where it was allowed) are not there; the duty has no such right.
- A keeper allowed before keeps the kinds it had; the new ones come only with a new allowance.

## What does each kind tell?
- `sign_in_counts` (`days` 1 to 30): successful, refused, refused by reason, locks after failed attempts, whether that lock is on. State: none refused, some refused, sign-ins were locked.
- `file_integrity`: the kept result with System Status' sentence, when it was checked, how many files changed and are missing. State: intact, changed, not known, never checked, off (development mode). An `id` opens the names of the files, through `ws_watch_text()`, and marks the job (`job-outside-words-mark.md`).
- `update_state`: `pg_update_check_state()` with System Status' sentence, the installed version, the last check and the last answer.
- None starts a scan or an update check: the integrity result is read by `pg_problem_report_source_integrity()`, the update by what the last check kept.

## What is never told?
- Who signed in or tried to, an IP address, a browser, a password, a key, what a changed file holds. The counts' note sends the reader to the Site Log.

## What is "not counted on this site"?
- A verdict on the sign-ins; tries at a sign-in that is locked already (the log gets no line); the version that waits; the number of files when the Site Log was emptied after the check.
- `records_from` says from when the log covers the period.
- A refused password change is not a sign-in and is not counted.

## How are sign-ins counted?
- From the Site Log's lines, which stand in the language they were written in: `ws_watch_sign_in_patterns()` asks for each sentence of `ws_watch_sign_in_sentences()` in every language (`pg_lang_wordings()`).
- A line may hold a visitor's typed words, so the longest fixed beginning is asked first and a line counts once.
- A new sentence for a sign-in that succeeds or is refused has to be added to `ws_watch_sign_in_sentences()`; the test is red until it is.
- Measured on a sandbox, 200,000 lines within 30 days: 1.9 s. (confirmed 1, 2026-12-28)

## Who is given them?
- The person: role < 3, as on the Site Log, System Status and Software Update; the one who allows the duty has to hold it (`ws_keeper_holder()`).
- The assistant's application: `site_log:read` for the sign-ins, as the API asks for that log, `system:read` for the other two. An assistant's application is made without both (`api_assistant_scopes_left_out()`): an administrator adds them in Application Access. Without one the answer says which is missing.
- An outside agent gets none of the three.

Tests: `tests/workspace_watch_reads_test.php`, `site_keeper_screen_test.php`.

Related: docs/memory/workspace/watch-reads.md, docs/memory/workspace/site-keeper-overview.md
