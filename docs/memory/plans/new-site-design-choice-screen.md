---
name: new-site-design-choice-screen
description: Plan part (owner 2026-12-01): the installer's screen drawn anew in the panel's look with Bootstrap 6: its frame, each step's fields, the progress and result, what leaves the old screen
---

## What is asked?
- Owner (2026-12-01, agent channel message 177): "kurulum ekranını baştan yaratalım modern hatlarla ve kullanım kolaylığıyla ayrıca arayüz layoutuna uygun bootstrap 6 ile".
- Today the screen is drawn inside `install/index.php` (9,876 lines) with its own style block and a side column; it is not patched, it is drawn anew.

## Where does the new screen live?
- Architect (2026-12-01): the drawing leaves `install/index.php` for files under `includes/install/` (one for the frame, one a step or state), its style for a source of the panel's stylesheet, its script for a file of its own. What `install/index.php` checks and writes (the form's field names, the requests, the stream of the run) stays, so the command line installation and a continued run are not touched.
- Only parts of the Design examples screen (`design_examples.php`) and Bootstrap 6 classes; no colour or size of its own beside the look's variables (`ui/screen-composition-rules.md`); light and dark follow the browser.

## How is the frame put together? (ND4)
- A top bar: the Pinegrap logo on the left; on the right the version and, on a new installation, the language chosen, as a menu that changes it at any step.
- Under it the stepper, five numbered steps with their names; a finished step is a link back. At 390 px it is one line "Step 2 of 5: Database" over a progress bar.
- One column in the middle, 720 px at most (the Design step takes 1440 px): the step's heading, one line saying what it is for, the fields; at its foot "Back" (quiet, left) and "Continue" (primary, right), which stay at the screen's bottom on a phone. No side column: "What is new in this version" belongs to the upgrade state only.
- A field's fault is said under the field when it is left and again on "Continue", which goes to the first faulty field; no step is left with a fault.

## What does each step hold? (ND4)
- Language: the languages as choice tiles, the browser's first and chosen. Under them the server's checks: one green line "This server is ready" that opens the list, or the failing checks open, each with what to do. A quiet link "Restore a backup instead".
- Database: server, database name, user name, password; "Advanced" folded (port, table prefix). "Continue" tests the connection itself and says the fault in words under the fields; no separate test button.
- Administrator: site name, e-mail, user name, password with show/hide and its strength.
- Summary: the four choices as rows, each with "Change" that returns to its step, and the primary "Install".

## How do the run and the other states look? (ND6, ND7)
- The run replaces the Summary's column: the steps of the run as a list ticking live, a progress bar, and on a fault the step's message with "Try again". The result: one success block and the primary "Set up your site" (`ui/first-day-sign-in.md`).
- Restore: the backups as a list of rows (date, size, version) with one chosen, the zip upload as a drop area under it, then Database and Summary.
- Lock screen, existing site's warning, upgrade, its failure and roll-back, demo notice: each one column in the same frame, one primary button, the rest quiet (`platform/install-existing-site-warning.md`, `update-rollback-installer.md`).

## What is shown to the owner?
- Owner (2026-12-01, message 161): "install ekranı ekran görüntülerini atarsın değerlendiririz". After ND4 and after ND5 lands the architect posts the steps' pictures in the agent channel; what he says there becomes a step. No step waits for it (`workflow/screen-described-in-plan.md`).
