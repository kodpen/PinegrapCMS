---
name: translation-run-session-release
description: Translations screen: a round of a running translation, a scan and a browser engine's batches let go of the session first, so the panel's other requests do not wait up to 20 seconds (#21792)
module: session_release, translate
---

## Why did the panel wait while a translation ran?
- `translations_action.php` held the session through each `run` round (`pg_tr_job_run_server($job_id, 20)`), and the screen sends the next round as soon as one ends. Every other request of the same browser waited in `session_start()` (`session-lock-light-requests.md`).

## Which of its calls let the session go?
- Those that ask an engine or read much, after the user, the right and the token are checked: `update`, `retry`, `again`, `package`, `results` and `run`.
- `translations_respond()` calls `pg_session_settle()`, so what such a call wrote into `$_SESSION` after all is stored.

Related: docs/memory/platform/session-lock-light-requests.md, docs/memory/platform/settings-pane-session-release.md, docs/memory/platform/session-release-file.md, docs/memory/core/content-translation-jobs-duplicates.md
