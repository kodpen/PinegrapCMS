---
name: panel-drawer-workspace-drawers
description: Workspace drawers and the ones PD1-PD3 left (Designer components) on the floating default: faults fixed, the closed-details focus fault, what stays
---

## Which drawers are these?
- Every drawer `offcanvas()` builds in `assets/js/workspace.js`, also reached as `PGWsKit.drawer.make` / `h.offcanvas` by the Workspace modules (mail, memory, approvals, page card, assist, calendars): New/Edit channel, the task drawer and New task (`.ws-tr`, `workspace_task_read.js`), poll, inbox, search, forward and the rest.
- The phone sheets: "+" tools and the task menu (`.ws-tools-sheet`, `.ws-menu-sheet`), a note's Versions (`.ws-cn-versions`, `workspace_channel_notes.js`), the table window sheet (`.ws-tw-sheet`).
- Data tables: the row form, Columns, Name and description, Import, Shared with, Deleted rows, Belongs to (`.ws-wt-drawer`, `includes/workspace/wtable_screen_bar.php`, `wtable_screen_grid.php`).
- Left by PD1–PD3: the design list's "Shared components and system widgets" (`#sd-comp-offcanvas`, `includes/designer_screen.php`).

## What was wrong on the floating default?
- `body.workspace .drawer.drawer-end, [id^="ws-"].drawer.drawer-end` squared the right corners, dropped the left line and swapped the shadow. Removed: the default draws them.
- `offcanvas()` drew a line under every head and `p-5 border-top` on the foot, and set an inline width `min(34rem, 100vw)`. Now no head line, the default's foot, and `--pg-drawer-width: 34rem` (48, 46, 60 rem where a module widens it), capped by Bootstrap.
- The data table row form and the Versions foot carried `border-top p-5`: gone.
- The "+" sheet rounded its top only and added the safe area inside its list; `.ws-cn-versions.drawer-bottom` and `.ws-tw-sheet.drawer-bottom` repeated a two-corner rule. All four corners and the bottom gap are the default's now.
- New task on a phone (`.ws-tr-new`) sat flush on the bottom edge at 100vw with 16 16 0 0 corners. It floats: the drawer's gap at the sides and under it, over the keyboard (`--ws-tr-kb`) and the home bar.
- The task drawer's foot (note pill and next step) stood 16 px in; now 20 like the body.
- Designer components: a line under the head and another under the Delete band (16 px sides), the table 3rem below the lead. The band is `.pg-sm-drawer-bar`, the lead `px-6`, the table starts under it and its first and last cells keep 20 px.

## What fault did the keyboard check find?
- Columns of a data table opened with focus left on `<body>`: `pg_ui.js` `focusShown()` chose the first field, which sat in a closed `<details>`. Chromium keeps boxes there (content-visibility: hidden), so `getClientRects()` passed and `focus()` did nothing. `canFocus()` also asks `checkVisibility()` now (`tests/pg_ui_dialog_focus_test.php`), for every dialog and drawer.

## What was checked and stays?
- The task drawer's own head (number and status, 56 px, no title size) and body padding 0 are its design (`ws-tr-*` rules) and stay.
- Versions rows are `.pg-list-row` (rounded rows inside the 20 px body), as the recipe draws them; not run line to line.
- Footers already went Cancel (ghost) then the main button; a data table row form has no Cancel and gets none (the plan changes no drawer's content).

## Which faults beside them were fixed?
- A user's rights drawer (Edit User › Content and Forms, Private Content): a sub-folder's wrapped name started at the label's left, not under its indent (four `&nbsp;` per level in the text). `get_acl_folder_tree()` sets `--pg-acl-depth` on the label and `.pg-perm-list` turns it into a start padding (1.125rem a level).
- Issue #15327: the mail card's "Sends at …" badge ran past the card at 390 px; `.ws-mail-card-head .badge` wraps (`white-space: normal`, `max-width: 100%`).

Related: docs/memory/ui/panel-drawer-default.md, docs/memory/ui/panel-drawer-store-drawers.md, docs/memory/ui/panel-drawer-settings-drawers.md, docs/memory/ui/drawer-inset-drawing.md
