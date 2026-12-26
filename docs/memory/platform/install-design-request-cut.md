---
name: install-design-request-cut
description: The design template's own request of a new installation, killed by the server or cut by a proxy: all or nothing, its note is free again, a finished run answers the screen that asks twice
module: install_design_cut
---

## What happens when the server kills the template's request?
- On a site from the baseline the whole template (pages, design, widgets, its set-ups, the shipping e-mail) is one database transaction: a killed run leaves the site as it was before it. Tried by killing PHP at 120 to 450 ms of a run of about 0.5 s.
- The request holds a file lock (`install_design_template.json.lock`), which goes with the process. A note taken by a dead run (`.running`) waits again (`pg_install_design_waits()`): "Try again" with the same key goes on, and so does the installer opened again by an administrator (`install-owed-panel.md`).
- Before, "Try again" answered "already being installed" for ever, and the installer opened again dropped the owed template, so the site stayed without a design or with half of one.

## How is a template never installed twice?
- What the run made is written into its note (`written`: the design's id and name) before the commit. A later request that finds that design in the database only answers.
- A finished run leaves `install_design_template.json.done` (no layouts in it): the screen a proxy cut off asks again with its key and gets the result. When that design has been deleted since, the answer is "missing" and nothing is made.

## What must a change keep?
- Nothing in that request may run DDL or a transaction of its own before the commit: it would end the outer one.
- The state (`restore.json`) is cleared after the commit only.
- A note from a starter site (not the baseline) runs without the transaction, as before.
- Test: `tests/install_design_cut_test.php`.

Related: docs/memory/platform/design-template-install-at-setup.md, docs/memory/platform/install-cut-before-ready.md
