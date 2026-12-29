---
name: site-keeper-steps-2
description: Step SK19 of plans/site-keeper.md: the emergency step that turns the maintenance page on at the alert that the software's files were changed; what it builds, its row on the keeper's screen, what a test counts
---

## Why this step now?
- Owner (2026-12-29, agent channel poll 646): "dosya değişti uyarısındaki bakım sayfası hemen" (the maintenance page at the files-changed alert, at once). On 2026-12-28 he had put it after 2026.11.0; its shape is in `workflow/decisions-made-product-437.md`.
- A step is in the version open when it lands.

## Which step?
- SK19 (M) The first emergency step: "Maintenance page on" at the alert that files of the software were changed. Screen check.

## What does SK19 build?
- The exception to `person_only` for the kind `maintenance_page` and this one caller, in `ws_change_apply()` and `ws_change_write()`, and the named permission `maintenance_page.update.on` (`workspace/change-kind-maintenance-page.md`). It is a permission of the keeper as a whole, not of a duty.
- The site itself carries it out as the alert is raised, through `ws_change_write_maintenance_page()`: no assistant is asked and no token is spent. Only the alert that files of the software were changed starts it.
- A check that could not be made, or one an update overtook, is no such alert and starts nothing (`core/integrity-false-alarm.md`, read first).
- It acts only while a keeper is set up, allowed and neither paused nor ended. In the trial week, and while the keeper does not act alone, it puts up the card and applies nothing. Quiet hours do not hold it.
- The report goes at once, with "Undo". After a person's Undo, or the mode turned off or changed by hand, the step rests until an administrator turns it on again.
- "Already on" proposes nothing. It never opens the site, never loosens a guard and never deletes.

## What does the screen get?
- The keeper's screen, part "Permission": a card "Emergency steps" with one switch row, "Turn the maintenance page on when the software's files were changed", off by default. Under it one line: a file changed by hand closes the site too. The row is the switch row of the Design examples screen.
- With no report channel or no report address the switch cannot be turned on; the row says what is missing and links to "Report". With one missing later the step does nothing and the alert goes out as ever.
- An administrator alone turns it on.

## What must a test count?
- Off by default: the alert alone changes nothing.
- On, with a running keeper: one change of the kind, by the keeper's actor, with its Undo mark; a second alert adds none.
- Paused, ended, the trial week, a keeper that does not act alone, a missing report channel or address: nothing applied.
- No other alert starts it, and no other kind passes `person_only` by this exception.
- After an Undo the switch reads off.
