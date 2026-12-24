---
name: install-screen-frame
description: The installer's frame (ND4): top bar and language menu, step line, 720 px column, Language tiles and server checks, Database Continue tests the connection, Summary rows with Change
module: install_first_day
---

## Where is the screen drawn?
- `includes/install/frame.php` (top bar, step line, panel, field, password, foot), `language.php`, `database.php`, `administrator.php`, `summary.php`; functions `pg_install_ui_*`. `install/index.php` calls them; the field names, the requests and the run are unchanged.
- Style: the installer block at the end of `assets/css/backend.src.css`. Script: `assets/js/pg_install.js` (bundle `pg_install.min.js`); the step machine is still inline (`install-other-states.md`).
- The Design step is `includes/install/design.php` (ND5, `install-design-step.md`); the run, the result and the restore way are `includes/install/run.php` (ND6, `install-run-screen.md`); the other states are `includes/install/states.php` (ND7, `install-other-states.md`).

## How is the frame put together?
- Top bar: logo left; "Version …" and the language menu (`#pg_install_language_menu`) right. The menu and the Language tiles set one hidden `default_software_language`; the menu hides while the upgrade is chosen.
- Step line: the Step line pattern (`.stepper.pg-steps`); `aria-current="step"` on the `li`; a finished step's button goes back, later ones are `disabled`. Under 576 px one line "Step 2 of 5: Database" (`#pg_step_line`) over `#pg_progress_bar`.
- One column of 720 px (`.pg-install-column`), 1440 px on the Design step (`.pg-wide-step` on `#install_fields`). No side column: the "Server check" card went into the Language step.
- Each step: heading (`h1.pg-install-heading`, the focus target), one purpose line, fields, a foot with Back quiet and Continue filled; under 576 px the foot is sticky at the screen's bottom.

## How are faults said?
- Under the field (`#<field>_error`), when a changed or faulty field is left (`PGInstall.onLeave`) and again on Continue, which focuses the first faulty field. A problem with no field (no source chosen) is a `role=alert` line at the step's top (`PGInstall.showProblems()`).
- Database: Continue posts `install_action=test_database`; an error is said in `#pg_db_fault` and the step stays; `warning` (a site in that database) opens the reinstall question on the Summary. The "Test the connection" button went.

## What does each step hold?
- Language: tiles (Choice cards), the chosen one first; the country (`install-country-field.md`); the server checks as one green "This server is ready" that opens the list, or the failing checks open with what to do and "All server checks" folded; "Restore a backup instead" opens `#pg_restore_way` (`install-run-screen.md`), "Install a new site instead" closes it and picks the new site. Open from the start for a chosen backup, an unfinished restore, or no starter on the server.
- Database: server, name, user, password with show/hide. No port or table prefix: `config.php` has neither.
- Administrator: site name, e-mail, user name, password with show/hide and strength. No confirm fields: `pg_install_fill_confirm_fields()` gives the server's confirm checks the asked value when a post lacks them (`$_POST` and `$_REQUEST`, which the form reads); the command line still posts both.
- The old "Advanced Options" (system SMTP, e-mail campaign job) went: none of its values was written anywhere; only an SMTP host gated the confirmation e-mail, which is now never sent from the installer (the result says e-mail is set up in the settings).
- Summary: value rows Language, Country with Currency and Time zone, Database, Administrator, Design (or Restored backup), each with Change (`.pg-install-change`); the foot's primary is `#submit`, labelled "Install".

## What pins it?
- `tests/installer_frame_test.php`, `installer_five_steps_test.php`, `installer_wizard_a11y_test.php`, `install_first_day_test.php`.

Related: docs/memory/platform/install-overview.md, docs/memory/platform/install-five-steps.md, docs/memory/ui/installer-wizard-a11y.md
