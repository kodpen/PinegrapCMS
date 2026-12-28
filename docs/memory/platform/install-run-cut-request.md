---
name: install-run-cut-request
description: A new installation request cut by the web server: the continuation waits for it, a run the server finished shows its result, a refused one leads to sign-in (#13137)
module: install_owed
---

## What happens to a cut request on the server?
- PHP usually goes on with it (`ignore_user_abort()` in the runner): the web server only cut the answer to the browser. Checked on a dev MariaDB (bug hunt, #13137): a request cut at 2, 6 and 15 s still finished the whole installation.
- With file sessions the screen's continuation waits at `session_start()` until the cut request ends (it holds the session again after `session_write_close()` + `session_start()`).

## How does the screen learn that a request was cut or killed?
- The browser fires no `load` for a frame whose answer breaks off, so the screen used to stand still for good. The running request holds a lock beside its progress file (`<progress>.json.lock`, `pg_install_run_hold()`); it goes with the process, a killed one too.
- The progress poll answers `run` (a word for that request) and `gone`; after three `gone` in a row for the same word the screen treats it as an ended frame and continues by itself (`pg_install_watch_gone()`, #23086). One word is judged once, so nothing is posted twice.
- Tried by killing the PHP workers while files were copied, tables loaded and tables swapped: each went on to the end in about 10 s.

## What does the continuation do when the request before is still at work?
- Sessions without a lock (Redis by default) let it through: it waits for the restore lock up to `pg_restore_continuation_wait()` (20 s), then answers with a continue so the screen posts again (`pg_restore_continuation_step()`: `again`). Before #13137 it showed "The installation was stopped" with the backup lock's text.
- Under the lock it reads the state again; when the request before ended the installation meanwhile (`ended`) it never starts a new one over it, and the frame says so with Control Panel and Installation.

## What does a continuation the installer's lock turns away see?
- The run was finished by the cut request (its progress file `done`, `pg_install_progress_done()`): "The installation is complete" with "The connection was cut before the answer reached this window, but the server finished the installation." and Control Panel (`pg_install_ui_cut_done()`). The screen's own poll after a cut shows the same block when it reads `done`.
- Otherwise (session gone, window over, `pg_restore_continuation_refused()`): "This installation can no longer be continued from this window." with Sign in; after sign-in the installation screen goes on. Without an administrator yet it leads to the installation screen instead (`install-cut-before-ready.md`). Before #13137 the lock screen loaded in the hidden frame and Continue looped on "stopped".

## Can a door run the owed last steps from a stale copy?
- No. Under the steps' lock `pg_install_owed_run()` takes the owed steps from the state on disk (`pg_install_owed_current()`); a state gone or of another installation answers `gone`, runs nothing and is not written back. Before #13137 a door holding an older copy ran every step again, the design template too.

Related: docs/memory/platform/install-owed-steps.md, docs/memory/release/upgrade-runner-behavior.md
