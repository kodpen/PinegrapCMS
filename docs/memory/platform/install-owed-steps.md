---
name: install-owed-steps
description: A new installation's last steps are owed in its state, run once by the door that finishes the versions; a waiting template note keeps the state; the panel sends to the run (#12603, #12632)
module: install_owed
---

## Why?
- Owner (2026-11-30): an installation stopped with a server time-out. Before #12603 one request ran every version; a cut lost the last steps.
- Now no request of a new installation runs more versions than fit `install_pause_budget()` (#12603, `release/upgrade-runner-behavior.md`), and the last steps are owed from the moment the site is in place (#12632).

## What are the last steps, and where are they kept?
- The list is `pg_install_owed_keys()` (site name, first-day switches, secure settings (`install-secure-settings.md`), new dashboard, new-site marker, design template's note, shipping e-mail, sample pictures, closed to search engines (`new-site-closed-to-search.md`), the Design step's purpose and "later", `install-design-step.md`).
- When the site is in place (phase `upgrade`), `pg_install_owed_new()` writes what they need into `data/temp/restore.json` under `owed` (starter language, site name, user id, the template's choices). Never the password.
- A backup is owed only the new dashboard of an administrator the installer created; with a design template the shipping e-mail is the template request's (`pg_install_owed_pending()`).

## Who runs them?
- `pg_install_owed_run()`: the installing request, then whichever door finishes the versions: the upgrade screen's step answer (`owed`, `design_key`), its no-script fallback, and the installer opened again by an administrator once `config.version` is the software's (a notice lists what was applied; autostart then does not redirect).
- Other doors go through `pg_install_owed_finish()`, which clears the state when nothing is outstanding and logs the steps.

## How is a step never run twice?
- Each step is written into `owed.done` and the state saved the moment it has run; a `GET_LOCK` per database keeps a second door out, and under it the steps come from the state on disk.
- The design note stores only a key's hash: while `data/temp/install_design_template.json` waits, a door with a screen writes it again and sends the new key; a door without one leaves the template owed.
- The password's modern hash is stored only by the installing request; other doors leave it to the first sign-in.

## When is the template paid; does the panel send to the run?
- Rule (architect, agent channel 272): a design template is owed until it is installed or given up after a day; its note having been written does not count.
- Same ruling: versions done, state in phase `upgrade`, something owed: an administrator opening a panel screen is sent once a session to the installer. Detail: `install-owed-panel.md`.

## What does the screen do when a request is cut?
- The installation's id is written into the session before the stream starts (`session_write_close()` + `session_start()`): a killed request never writes its session.
- The progress file carries it (`restore`). A frame ending without its end is posted again (`pg_install_after_cut()`); a second cut at the same step count shows "stopped" with Continue.
- The lock opens only for that installation's continuation: its id posted and in the session, state under an hour old (`pg_restore_upgrade_continues()`); before phase `upgrade`: `install-cut-before-ready.md`. A request the server finished: `install-run-cut-request.md`.

## What do the other doors show?
- The installer opened again when steps ran (`ran`, a backup's silent new dashboard too): only the result, its list (warning lines marked) and "Go to the control panel" (#12662, `install-existing-site-warning.md`). A design template is given up after a day (`install-owed-design-day.md`).
- An update whose upgrade failed: the upgrade screen offers **Roll back the update** (#12636, `update-rollback-installer.md`).

## What stays as it was?
- The command-line installation (`install-command-line.md`): no time limit, no deadline, one run; its last steps run in that run.
