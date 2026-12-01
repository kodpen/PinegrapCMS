---
name: install-owed-steps
description: The last steps of a new installation are owed in its restore state and run once by whichever door finishes the versions; a cut request is posted again (#12603, #12632, #12662)
module: install_owed
---

## Why?
- Owner (2026-11-30): a dev installation stopped with a server time-out, the site opened, the upgrade screen finished the remaining versions in 70 s. Before #12603 the last request ran every version after the 2021.3 starter dump in one go; a cut lost the site name, the template, the new dashboard and the other last steps without a word, and the screen said only "The installation stopped before it finished."
- Now no request of a new installation runs more versions than fit `install_pause_budget()` (#12603, `release/upgrade-runner-behavior.md`), and the last steps are owed from the moment the site is in place (#12632).

## What are the last steps, and where are they kept?
- Site name, legal documents, large image previews, the 2560 px cap, WebP, the scheduled checks, the new dashboard of the created administrator, the new-site marker, the design template's note, the shipping e-mail (`pg_install_owed_keys()`).
- When the site is in place (phase `upgrade`), `pg_install_owed_new()` writes what they need into `data/temp/restore.json` under `owed`: starter language, site name values, user id, whether the installer created the administrator, the template's id, name, starters, look and palette. Never the password.
- A backup is owed only the new dashboard of an administrator the installer created; with a design template the shipping e-mail is the template request's (`pg_install_owed_pending()`).

## Who runs them?
- `pg_install_owed_run()`: the installing request, then whichever door finishes the versions: the upgrade screen's step answer (`owed`, `design_key`), its no-script fallback, and the installer opened again by an administrator once `config.version` is the software's (a notice lists what was applied; autostart then does not redirect).
- Other doors go through `pg_install_owed_finish()`, which clears the state when nothing is owed and logs the applied steps.

## How is a step never run twice?
- Each step is written into `owed.done` and the state saved the moment it has run; a `GET_LOCK` per database keeps a second door out (it runs nothing and says so).
- The design note stores only a key's hash: while `data/temp/install_design_template.json` still waits, a door with a screen writes it again and sends the new key. A door without a screen (automated upgrade) leaves the template owed.
- The password's modern hash is stored only by the installing request; other doors leave it to the first sign-in.

## What does the screen do when a request is cut?
- The installation's id is fixed before the stream starts and written into the session at once (`session_write_close()` + `session_start()`), since a killed request never writes its session; `pg_restore_begin()` takes that id.
- The progress file carries it (`restore`). A frame that ends without its end is posted again (`pg_install_after_cut()`); only a second cut at the same step count shows "stopped" with a Continue button.
- The lock opens only for that installation's continuation: its id posted and in the session, phase `upgrade`, state under an hour old (`pg_restore_upgrade_continues()`); the id opens no other action.
- A cut between the swap and phase `upgrade` (charset conversion, config.php) still meets the lock.

## What do the other doors show?
- The installer opened again when steps ran (`ran`, a backup's silent new dashboard too): only the result, its list (warning lines marked) and "Go to the control panel" (#12662, `install-existing-site-warning.md`). A design template is given up after a day (`install-owed-design-day.md`).
- An update whose upgrade failed: the upgrade screen offers **Roll back the update** (#12636, `update-rollback-installer.md`).

## What stays as it was?
- The command-line installation (`install-command-line.md`): no time limit, no deadline, one run; its last steps run in that run.
