---
name: translation-run-session-release
description: Translations screen: a running translation, a scan, a browser engine's batches and a CSV import let go of the session first, so the panel does not wait up to 20 seconds (#21792)
module: session_release, translate
---

## Why did the panel wait while a translation ran?
- `translations_action.php` held the session through each `run` round (`pg_tr_job_run_server($job_id, 20)`), and the screen sends the next round as soon as one ends. Every other request of the same browser waited in `session_start()` (`session-lock-light-requests.md`): the File Manager stood on "Loading…", a settings page opened after 19 s.

## Which of its calls let the session go?
- After the user, the right and the token are checked, `pg_session_release()` is called for `update`, `retry`, `again`, `package`, `results` and `run`: they ask an engine or Claude's routine, scan the site (up to 20 s a turn) or follow one another without a pause.
- The CSV import lets it go around `pg_tr_csv_import()`.
- The other calls (save, approve, clear, review all, keep as in the source, the CSV export) keep it: with 3,000 texts each took under 0.3 s.

## What is written to the session after that point?
- By the six JSON calls nothing: the token is only read, the sign-in's own values are written in `validate_user()`, `log_activity()` writes the database. `translations_respond()` calls `pg_session_settle()` all the same, so a later write is not lost.
- By the import its messages, the refused import's tick and character set (`liveform`): `pg_session_settle()` stores them before each `go()`.
- An `exit` added to one of these paths past `translations_respond()` or the import's two `go()` calls needs `pg_session_settle()` before it.

## Can two rounds now meet?
- Of one job no: `GET_LOCK` in `pg_tr_job_run_server()` answers `busy` (`core/content-translation-jobs-duplicates.md`), as it always did for two people.
- "Stop" in the drawer of "Activity" now answers at once in a second tab; before it waited for the round. The batch the engine is working on is still written, the job stays cancelled.

## What was measured?
- Sandbox (PHP 8.6 built-in server, 6 workers), a stand-in engine of 6 s a batch, `settings_languages.php` sent 0.5 s after a round: 17.9 s before, 0.23 s after. A 3,000-row import with a call beside it: 2.14 s before, 0.01 s after.
- Pinned by `tests/translation_run_session_test.php`, which runs the page itself and takes the session's lock while the engine is asked. PR #21801.

Related: docs/memory/platform/session-lock-light-requests.md, docs/memory/platform/settings-pane-session-release.md, docs/memory/platform/session-release-file.md, docs/memory/core/content-translation-jobs-duplicates.md
