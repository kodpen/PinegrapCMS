---
name: install-owed-panel
description: A design template stays owed while its note waits (the state and continue_id are kept, a cut last request gets a new key); the panel sends an administrator once a session to the installer's owed run
module: install_owed
---

## When is the design template paid?
- While the note waits (`pg_install_owed_note_waits()`), the install request keeps the state and the session's `continue_id`; a request cut before the confirmation and the last frame is posted again, passes the lock and gets a new key. Before this a cut there lost the key and the resent request met the lock.
- `pg_install_owed_finish()` drops the state only when nothing is outstanding (`pg_install_owed_outstanding()`: a step not run or a waiting note). The template's request (`includes/install_design_template.php`) ends the state once the template is written (`pg_install_owed_settled_by_template()`).

## Does the panel send to the owed run?
- Versions done, state in phase `upgrade`, something outstanding: the administrator lands on `install/index.php`, which applies it and shows the result with "Go to the control panel" (the reopened-installer door, no new screen).
- `pg_require_owed_install_run()` in `includes/fn/auth.php`, called by `validate_user()` after the schema gate: `is_file()` on the state first, nothing loaded without it; a GET of a screen directly in the software directory only (`pg_install_owed_panel_request()`: no XHR, fetch, `api.php`, `mcp.php`, cron or site page); a manager or designer is never sent.
- Once a session: `$_SESSION['software']['install_owed_checked']` is set before the redirect, so a lock held in another window makes no loop.
- The reopened screen lists the template's rows (installed, starter pages removed, shipping e-mail) in its notice (`pg_install_design_row()`); its "Try again" is the filled `pg-button`, as "Go to the control panel".

Related: docs/memory/platform/install-owed-steps.md, docs/memory/platform/install-owed-design-day.md
