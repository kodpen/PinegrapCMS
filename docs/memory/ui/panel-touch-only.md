---
name: panel-touch-only
description: The panel by touch only (phone, tablet, no mouse): picking several list rows by a long press, the File Manager's selection circle, why the two differ, what a touch hunt of the panel found working
---

## How does a finger pick several rows in a list?
- Architect's answer inside the owner's "no row checkboxes" decision (`workflow/decisions-made-product-22.md`): a long press (500 ms) on a row starts a multi-selection, the taps after it add or take out rows. With nothing selected a tap is what it was: it picks its row alone (#18134).
- `pg_list_table.js`: `Driver.prototype.bindHold()` and `hold()`; `this.holding` is the multi-selection, it ends with the last row taken out, the cross or Escape. Pure parts with a Node test: `tapToggles()`, `holdSlipped()`, `holdHintDue()`.
- The kind of the pointer decides (`pointerType` touch), never the width: a mouse on a laptop with a touch screen works as ever.
- The long press works on the whole card, the name's link too; the browser's link menu, text selection and drag stay shut there. A short tap on the name opens the record. A field of quick edit keeps its own long press (caret, paste).
- A finger that moves more than 8 px, a scroll or a second finger ends the press.
- The details panel shows the row tapped last.
- Before, a second tap replaced the first row, so a phone could pick one row or all of them.

## Who is told of the long press?
- A person who taps a second row while one is selected reads "Press and hold a row to select more than one" where "Undo the previous selection" stands, for 10 seconds: once a page, three times a browser (localStorage `pg.list.hold_hint`).
- Below 768 px Select all shows its icon alone meanwhile, so the selected bar keeps its two rows at 390 px. At 360 px the line takes three lines of text and the bar is 15 px taller.

## How does a finger pick several items in the File Manager?
- With the selection circle (`.sel-dot`, `view_folders.php`), on tiles and list rows. Under `(hover: none)` it is always drawn; with a mouse it shows on hover, and a list row has none.
- It answers on 44 px (`::before`). On a tile that place reaches out over the gap between tiles; on a photo tile it still covers the picture's corner, where the circle is drawn. In a list row it ends before the name.
- The rename field is 16 px under a finger, else an iPhone zooms in.

## Why do the two screens differ?
- In a list the long press was free. In the File Manager it opens the item's menu, so picking needs a mark of its own. The list driver gets no circle.

## What works by touch as it is?
- Read by taps and drags at 390 and 820 px: main menu drawer, sort, columns, filters, quick edit, date picker, File Manager's menu, rename, "Move to…", card menus of the Board and My Tasks, My calendar's "Move to…", a message's menu, the site toolbar and its edit pencils.
- Order by dragging in My Notes' tabs, Workspace templates and document rows is the browser's own drag, which a phone starts by a long press; not proved in an emulator.

Related: docs/memory/ui/list-table-driver-browser.md, docs/memory/ui/list-screen-phone.md
