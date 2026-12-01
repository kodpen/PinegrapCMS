---
name: bug-hunt-areas-installer-continued-run
description: Bug hunt of the installer's continued run (2026-12-01): an installation stopped half-way and opened again, its owed last steps and result screen; four faults fixed, what read clean
---

## What did the hunt cover?
- `includes/fn/install_owed.php`, the doors that run the owed last steps (installer opened again, upgrade screen step answer, no-script upgrade), `pg_restore_upgrade_continues()`, the cut-and-post-again script, the design template's request.
- On the sandbox at 1440 and 390 px, light and dark: a fresh browser installation on a second database (two requests and the template request), the installer on a database holding a site, a state owed by a starter, by a backup, with a design template, with the lock held, and an upgrade from 2026.4.10 finishing owed steps.

## What was found and fixed?
- A restored backup owes only the new dashboard, a step with no line: the installer opened again said "nothing left to apply" beside the existing-site warning. The run now lists the steps it ran (`ran`).
- The "being applied in another window" notice was a green success with a check: now an information notice.
- An owed design template was installed days later over a site worked on since (`platform/install-owed-design-day.md`).
- A warning line among the owed steps read as one more success: now marked.

## What read clean?
- The result-only screen, the existing-site warning and the wizard at both widths and themes; the upgrade screen listing owed steps; a fresh installation's two requests and its template; no PHP notice, no console error but the design previews' sandboxed frames.

## What was left?
- `install/index.php` was held by the five-step frame PR (#12732): faults there were reported to the coordinator, not fixed.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/platform/install-owed-steps.md
