---
name: bug-hunt-areas-panel-phone
description: Bug hunt of the list screens on a 390 px phone (2026-12-01): iOS zoom, popovers left by a tap, the selection bar jump, the cut order status select; what read clean
---

## What was the area?
- Owner (agent channel message 234): the panel on a phone at 390 px. List screens (Pages, Products, All Orders, Contacts, Submitted Forms, the file manager), their toolbars, row actions and the dialogs they open. The top bar and main menu (`bug-hunt-areas-toolbar-side-menu.md`) and the Workspace were left out.
- Run on a `setup_sandbox.sh` instance in headless Chromium with touch emulated, at 390 × 844, 390 × 450 (keyboard) and 1440 px, light and dark: page scroll width, every opened menu, dialog and sheet measured, pictures read.

## What did it fix?
- Toolbar search, filter selects and list fields were 14px: iOS zoomed in on a tap and stayed zoomed. Now 16px under `(pointer: coarse)` (`ui/list-screen-phone.md`).
- A tapped hover popover (a row's SEO score) stayed over the list; one whose control was redrawn stayed for every pointer (`ui/list-screen-phone.md`).
- Selecting a row grew the selection bar by up to four lines of bulk buttons (Contacts: 210 px) and pushed the row away; the buttons now share one scrolling line (`ui/list-screen-phone.md`).
- All Orders' status select was 66 px, "Ta…" (then "Tamaml…" for both Incomplete and Complete); it now takes the rest of Sort's row (`commerce/orders-list-figure-strip.md`).

## What read clean?
- No page wider than 390 on the six screens, either theme. Every toolbar menu, the columns menu, the period menu and the file manager's menus open inside the screen.
- Pages' bulk edit dialog, Contacts' group dialog and the delete confirmation fit 390 × 844 and 390 × 450 with their foot on screen and their body scrolling; the Details sheet opens only once a row is picked (by design, `pg_list_table.js` `detailsOpen()`); Advanced Filters keeps its Update bar on screen.

## What was left?
- A Bootstrap 6 menu shifted into the screen touches its edge (Floating UI `shift()` without padding in `bootstrap.js` `_getFloatingMiddleware()`): Pages' Sort menu ends at 390, its columns menu starts at 0. Needs a `pgUI`-wide change.
- Contacts and Submitted Forms keep old toolbar buttons (`btn-solid theme-primary`, `btn-link`), counted by `tools/check_look.php`.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workflow/bug-hunt-areas-phone-dark-new-screens.md
