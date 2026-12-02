---
name: install-existing-site-warning
description: The installer on a database that holds a Pinegrap site warns above the first step, not on the run that applies owed last steps (#12655); first card "Language"
---

## What does the installer show when a site is already installed?
- A warning above the wizard: "A site is already installed in this database.", what going on deletes (pages, content, users, settings) and a "Back to the control panel" link to `welcome.php`.
- The hero line under "Pinegrap installation" reads "A new installation replaces the site in this database." instead of the six-steps promise.
- It is set from the same table check that finds `config`, `page` or `user` (`$install_site_exists`); a signed-out visitor still gets the lock screen first.

## When is it hidden?
- While an upgrade of the site is offered and chosen: it hides and shows with the hero in `pg_install_update_mode()`, and starts hidden when the form opens on the upgrade.

## What does the run that applies owed last steps show?
- Architect (2026-12-01): only the result. The success notice listing what was applied and one primary button "Go to the control panel" (`../welcome.php`); no warning, no hero line, no progress row, no wizard.
- Taken from `pg_install_owed_is_result()` (`includes/fn/install_owed.php`): a step run (`ran`, a silent one such as a backup's new dashboard included) or a design template still to send. A design template still owed keeps its line and its request on that screen.
- A lock held by another door, nothing applied, or a later opening with nothing owed: the existing-site screen as above.
- The lock held by another window adds an information notice (hourglass) "being applied in another window" above it, never the green success.
- Why: issue #12655, the "installation is now complete" notice stood above the offer to replace that same site.
- Tests: `tests/installer_existing_site_test.php`, `tests/install_owed_test.php`.

## What is the first step's card called?
- "Language" since the installer has five steps (`install-five-steps.md`); the Source step is gone. "Installation Folder" is used nowhere.

## Why?
- Issue #12596: an administrator opening `/pinegrap/install/` on an installed, up-to-date site saw the new-installation screen; only a note on the Database step said the Pinegrap tables are reset.
- Test: `tests/installer_existing_site_test.php`.
