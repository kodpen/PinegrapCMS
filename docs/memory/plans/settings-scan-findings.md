---
name: settings-scan-findings
description: Faults the 2026-11-21 scan of the Site Settings panes left on Languages and Maintenance; a step deletes its lines, the last one the file
---

## What is this list?
- The research agent opened 19 panes (40 views) at 1440 and 390 px on 2026-11-21 (agent channel message 11676). The rules the faults broke: `ui/screen-composition-nesting.md`.
- The shared style (`ui/settings-card-shared-style.md`) and the planned panes' lines (General, Communication, Accounts and sign-in, E-mail) are done. A step that fixes a line here deletes it in its own PR; the last line's PR deletes the file.

## Which faults are left?
- Languages and Translation: a double left edge, lower-case "ready".
- Updates and maintenance: the 10% bubble always open, a missing line, the mini map on a one-line command; its plan closed without them (`ui/settings-maintenance.md`).

## Which plan takes each line?
- Languages and Translation: `settings-languages-tidy.md` (SL3). The Updates and maintenance line has no plan.
- Team and working hours has no line left: the member table and the label weights were fixed in #12350 and #12386 (`ui/settings-team.md`). Fediverse and Integrations had no line here and are done (`ui/settings-fediverse.md`, `ui/settings-integrations.md`). The six panes are drawn on one sheet: `ui/settings-last-panes-drawing.md`.

Related: docs/memory/ui/screen-composition-nesting.md, docs/memory/plans/settings-tidy-census-order.md
