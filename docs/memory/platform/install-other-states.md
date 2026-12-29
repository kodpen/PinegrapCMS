---
name: install-other-states
description: The installer's other states in its frame (ND7): lock screen, existing site, upgrade with checks and roll-back, its end and stop, demo notice, reinstall question; the step machine still inline
module: install_first_day
---

## Where are they drawn?
- `includes/install/states.php`, functions `pg_install_ui_*`: `state()` (one column: heading, purpose line, body, foot), `notice()`, `page()` (top bar over a state, for the pages of their own), `lock()`, `demo()`, `existing_site()`, `version_warning()`, `upgrade()`, `upgrade_row()`, `rollback()`, `upgrade_done()`, `upgraded()`, `upgrade_locked()`, `reinstall()`.
- Style: the "other states" part at the end of the installer block in `assets/css/backend.src.css`; it also holds what the steps still used from the old inline block (`.pg-wizard-on` panels, `.pg-source`, `.pg-radio`, `.pg-drop`, the 1440 px `main`).
- `install/index.php` has no `<style>` block, no card, `btn btn-`, navbar or side column left (`tests/installer_states_test.php`). Its footer is one quiet line.

## What does each state hold?
- Lock screen: "A Pinegrap site is already installed on this server", Email and Password (show/hide), attempts left under the password, why the screen exists as a quiet line; foot "forgot password" quiet, **Unlock** filled. A lock-out disables both fields and Unlock and says the minutes.
- Existing site: a warning notice in the column above the steps, "Back to the control panel" quiet (`install-existing-site-warning.md`).
- Upgrade (`#pg_upgrade_panel`): from → to as pills with the count, the versions as rows of the checks' list (database ones amber), "Before you start" checks with "Back up the database now" quiet, the database notice, "Added since …" folded (the upgrade's only "what is new", `install-version-news.md`), foot Give up quiet and the Start the upgrade button moved in by the script.
- The value of a check wraps in its half of the row on a wide screen and goes under the text on a phone: "Large tables" names every table over the limit with its rows and size, and unwrapped it squeezed the name and its help to one word a line (#23354).
- Under the upgrade's foot: "Roll back the update" (archives as backup-style radio rows, quiet button) and "If you want to reinstall instead" (quiet button `#pg_install_mode_card`). Starting the run hides the last two (`#pg_upgrade_reinstall`, `#pg_update_rollback`). What the heading says before, during and after the run: `install-upgrade-run-states.md`.
- Upgrade done: one success block (Control Panel filled, View Site quiet) streamed or built by the script; a form posted without script gets `upgraded()` on a page of its own. Stopped: the fault with Try again; another run holding the lock: a warning with Refresh.
- A new installation cut before its administrator was added: `pg_install_ui_cut_unowned()` in the lock screen's place, no fields, the way on and Refresh (`install-cut-before-ready.md`).
- The site's database cannot be reached: `pg_install_ui_database_fault()`, before the lock is asked, with Try again (`install-database-fault.md`).
- Demo notice: one state, "Back to the installer" filled. Reinstall question on the Summary: a red notice with the `pg-checkbox` box.

## What is still inline?
- The step machine (about 1,400 lines with 90 `lang()` strings put in by PHP) is still the page's inline script; moving it into `pg_install.js` alone is over one step's size and is no step of any plan yet. The design tiles' markup is also still built in `install/index.php` and handed to `pg_install_ui_design_step()`.

Related: docs/memory/platform/install-screen-frame.md, docs/memory/platform/install-run-screen.md, docs/memory/platform/install-existing-site-warning.md
