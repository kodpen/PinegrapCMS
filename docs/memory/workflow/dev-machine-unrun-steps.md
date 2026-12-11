---
name: dev-machine-unrun-steps
description: After a pull on dev.pinegrap.com: the open version's schema steps do not run by themselves, how to tell which are missing, and how they are run with the owner's go-ahead
---

## Do the open version's steps run when dev is pulled?
- No. The checkout is fast-forwarded (`git merge --ff-only origin/development`), and a step added to the open version after the site last ran its upgrade stays unrun: the site already stands at that version, so nothing starts the upgrade.
- Seen on 2026-12-11: after a pull of 186 commits the database lacked `ws_channel_task_fields`, `ws_tasks.fields`, `ws_share_links.show_people` and `page_item_translations`. The Board's "⋯" ("More board actions") was missing, and the owner took the board for unchanged.

## How is a missing step told?
- Never from the range just pulled: it says nothing about steps an earlier pull left unrun. The architect answered "Repair Software is not needed" from the pulled range and was wrong.
- Read the last steps of the open version in the migration and look for their tables and columns on dev (`SHOW TABLES LIKE …`, `SHOW COLUMNS FROM …`), read-only.

## How are they run?
- Settings › Jobs › Repair Software › "Run the database upgrade steps again" (`release/rerun-upgrade-steps.md`), from the version the open one started at. Steps already in place are skipped and no data is removed.
- It writes to the database, so the owner says yes first in his own words (`dev-machine-testing.md`); on 2026-12-11 he did by agent channel poll 106.
- The button asks with a `confirm()` that the built-in browser pane answers Cancel: the form `#rerun_form` is submitted from script once the owner has said yes.
- Afterwards: the page's summary line ("566 statements, 552 were already in place" that day), the version shown, the missing tables present, and a count of a table that must not change.

Related: docs/memory/workflow/dev-machine-testing.md, docs/memory/release/rerun-upgrade-steps.md
