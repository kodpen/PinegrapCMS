---
name: install-existing-site-warning
description: The installer opened on a database that holds a Pinegrap site says so above the first step, with a way back to the panel; the first step's card is headed "Source" (issue #12596)
---

## What does the installer show when a site is already installed?
- A warning above the wizard: "A site is already installed in this database.", what going on deletes (pages, content, users, settings) and a "Back to the control panel" link to `welcome.php`.
- The hero line under "Pinegrap installation" reads "A new installation replaces the site in this database." instead of the six-steps promise.
- It is set from the same table check that finds `config`, `page` or `user` (`$install_site_exists`); a signed-out visitor still gets the lock screen first.

## When is it hidden?
- While an upgrade of the site is offered and chosen: it hides and shows with the hero in `pg_install_update_mode()`, and starts hidden when the form opens on the upgrade.

## What is the first step's card called?
- "Source", the step's own name, in the card heading, its radio group's label and the summary row of the last step; "Installation Folder" is no longer used there.

## Why?
- Issue #12596: an administrator opening `/pinegrap/install/` on an installed, up-to-date site saw the new-installation screen; only a note on the Database step said the Pinegrap tables are reset.
- Test: `tests/installer_existing_site_test.php`.
