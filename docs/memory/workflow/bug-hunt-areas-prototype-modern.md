---
name: bug-hunt-areas-prototype-modern
description: Bug hunt of the Prototype view's modern look (2026-12-04, plan prototype-modern PM1-PM5) on a sandbox at 1440 and 390 px, light and dark; five faults fixed, what read clean, what was left
---

## Which area was hunted?
- The Prototype view after PM1 to PM5 (#12402, #12425, #12449, #12466, #12511): the canvas bar in every state, the Problems list, the frames, Fit far away, reading, failed, view mode.
- Sandbox (`setup_sandbox.sh`), Playwright in Chromium, panel in Turkish: the Bakery template opened as 64 tabs, then saved; the read answered 500 or never; a second tab of the same user put the first in view mode, and took the design over while its view was open.

## What did the hunt's PR fix (#13130)?
- View mode hid the whole canvas bar in the Prototype view: no Design switch, Problems, zoom, Play or Share; only Escape led out (designer/designer-collab-view-mode.md).
- While the links were read, or after a failed read, the bar said "No problems" with a green tick, and a failed re-read left the old list openable (designer/prototype-far-and-states.md).
- A takeover or a freed lock while the view was open changed nothing until another frame was selected: no "Viewing only" strip, Sketch and New page still on; the one-page card was offered on a locked tab.
- The view-mode strip took the light panel theme's ground: Note and Check again white on pale orange.
- On a phone the strip's words stood in a column a few letters wide, about 230 px high, Check again cut off.

## What read clean?
- Problems: its count equals the list's rows; a page row selects and shows its frame, a link row picks it, "Set a target" opens the target menu; Escape refocuses the button. At 390 px the list stays inside the screen.
- Play and Share on a saved design, hidden on unsaved tabs; the bar scrolls sideways at 390 px as decided; the Links drawer and the Flows tab at 390 px.
- Far away: names at 12 px, the folded "E-mail pages · 13" band with Show, the legend card.

## What was left?
- The page pictures' sandboxed frames log "Blocked script execution" in the console: the frame runs no script by design (designer/prototype-picture-check.md).
- In view mode a link's target control still opens; choosing a page is refused with the read-only note (`_sdMayEdit()`), so it was not counted.
- Opening a template as tabs several times makes shared parts "[1]", "[2]": outside this area.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/designer/prototype-overview.md
