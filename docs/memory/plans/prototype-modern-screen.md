---
name: prototype-modern-screen
description: Plan prototype-modern, the screens in words: Prototype mode's composition, the canvas bar's zones, the side panel, the Problems list, the map far away, Share, the states, narrow widths
---

## Where is the plan?
- `prototype-modern.md`. The sheet: `designer/prototype-modern-drawing.md`, boards S1 to S9.

## How is Prototype mode put together? (PM1)
- Top to bottom: the studio's top bar, the page strip, the canvas bar, the map with the side panel at its right, the status bar. The left column, the Options column, their rails, the context band and the bottom panel are not drawn while the view is open.
- The side panel is 320 px, where the Options column stood: a `pg-seg` with "Links" and "Comments" (its badge on the tab), and in its head the quiet icon button "Hide the panel". Hidden, a 32 px rail stays with "Show the panel" and the Comments badge.
- Under 1,100 px the panel is 280 px. Under 768 px it is a drawer over the map's right side, opened by the icon button "Links" at the bar's end.

## What does the bar carry, left to right? (PM2)
- One row, never two; too narrow, it scrolls sideways.
- The switch "Design | Prototype".
- The map: the count "37 pages · 83 links" as text; the button "Problems · 4"; − "36%" + and "Fit".
- The menu button "View": the switches "All arrows", "Shared parts", "E-mail pages", "Legend".
- The switch "Sketch" and "New page".
- The icon button with the tip "Search (Ctrl+F)"; the menu button "More": "Tidy up", "Read the links again", "Shortest path…".
- At the right end "Play" and "Share", outlined, icon and word. No filled button: Publish in the top bar stays the screen's one.
- "Problems" has three states: quiet "No problems" with a tick; amber "Problems · N"; red "Problems · N" when at least one link is broken.
- Folding: the count first, then the words of Sketch, New page, View and More (their tips stay); Play and Share keep their words down to 768 px.
- Gone from the bar, each with its new place: "N broken" and "N to check" (the Problems button), "Suggest targets · n" (the list's group head), "Links" and "Comments" (the panel's tabs), "All arrows" (View), "Tidy up", "Read the links again" and the path button (More).

## How is the Problems list put together? (PM3)
- One list under the button, a group only when it has rows: "Broken links", "Links without a target" with the head action "Suggest targets", "Pages no link leads to".
- A row: "frame · label", why in a second line, and its action ("Set a target" opens the target menu; a broken row picks the link).
- None: the list says "No problems" and "Every link leads to a page, and every page can be reached."

## What does the map show? (PM4, PM5)
- The bands with their headings as today; last the band "E-mail pages · N", folded to one row of name chips with "Show" until View › "E-mail pages" is on.
- The column "Shared parts": a shared part, or a system widget placed on two pages or more, each saying "on N pages". A system widget placed on one page has no box: its links are rows of its page under "From this page's widgets".
- Far away a frame is its picture and the page's name at 12 px on the screen, whatever the zoom; the head's counts come back from 35%.
- A legend card at the bottom left: "Page", "Shared part", "Link", "Broken link", "Link without a target", "Start"; its × closes it, View › "Legend" brings it back.

## How does Share open? (PM2)
- "Share" opens today's "Share prototype" dialog with today's labels, drawn dark on the chrome's `--sd-*` tokens. The Preview menu's row stays.

## Which states? (PM5)
- Reading: skeleton frames and "Reading the links…". Failed: an inline alert "The links could not be read." with "Read again".
- One page: its frame and a card "Add the next page" with "New page" and "Sketch a page".
- Viewing only: a quiet strip "Viewing only: links cannot be changed here."; Sketch, New page and Tidy up are disabled, Play and Share stay.

Related: docs/memory/plans/prototype-modern.md, docs/memory/ui/screen-composition-rules.md
