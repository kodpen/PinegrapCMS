---
name: site-keeper-emergency
description: The Site keeper's emergency steps: a step a person allowed beforehand, bound to the alert that starts it (the maintenance page on), told at once by e-mail; what holds it and its way back
---

## What is an emergency step?
- A step the site already has as a record change, allowed by a person under "Emergency steps" of the permission and bound to the alert that starts it. Nothing outside that list; it never loosens a guard and never deletes (`plans/site-keeper-care.md`).
- The first one is the maintenance page on: kind `maintenance_page` (`change-kind-maintenance-page.md`), its permission named `maintenance_page.update.on`.

## What holds it?
- What holds every change of the keeper: a pause, the trial week, `WS_SITE_KEEPER_ALONE` (`site-keeper-alone.md`). While one of them holds it, a card waits for a person.
- "Only a person applies this change" stays for every other caller and every other kind.

## How is it taken back?
- Undo on its card, by a signed-in person, also while the site is closed. The mail links to the card and does nothing by itself.

Related: docs/memory/workspace/change-kind-maintenance-page.md, docs/memory/workspace/site-keeper-gate.md, docs/memory/workspace/site-keeper-report.md
