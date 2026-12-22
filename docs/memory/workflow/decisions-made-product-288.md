---
name: decisions-made-product-288
description: Decisions made, product part 288 (2026-12-22, architect and designer): several rows chosen by touch on a list (long press), the File Manager's selection circle on touch, a board read past 500 tasks
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-287.md`.

## How are several rows chosen on a list by touch? (designer, 2026-12-22, #18134)
- Inside the owner's rule of `decisions-made-product-22.md` (no row checkboxes, selection as in the File Manager, a tap selects on a phone). Before: a second tap replaced the selection, so a phone had one row or "Select all".
- A long press on a row starts choosing several: each tap after it adds or removes a row; when the selection is empty a tap selects one row again, as before.
- Told from a mouse by the pointer's kind (`pointerType` `touch`), never by the screen's width: a mouse on a touch laptop works as before. A finger that moves is a scroll, not a long press; inside a list a long press opens no browser menu and selects no text. A short tap on the name still opens the record.
- No new control is drawn. A person who taps a second row with one selected reads once, where "Undo the previous selection" shows, that a long press chooses several: at most three times a browser, kept in localStorage like the view settings.
- The details panel shows the row tapped last; the cross, Escape and Select all stay.

## Is the File Manager's selection circle shown on touch? (designer, 2026-12-22, #18134)
- Yes, always, on tiles and on the list view's rows, where the screen is used by touch alone; with a mouse it shows on hover as before. A long press there already opens the menu, so the circle is the only way to choose several.
- Its touch area is at least 44 px and does not cover the row's name or the tile's picture.
- The list driver gets no circle: a long press is free on lists and taken in the File Manager, so the two differ on purpose.

## What does a board read do past 500 tasks? (architect, 2026-12-22, #17957)
- The limit of 500 stays, but it is no longer silent: the answer is paged and says that more follow, and a column's count comes from a count query, not from the rows read.

Related: docs/memory/workflow/decisions-made-product-22.md, docs/memory/ui/list-table-driver-browser.md, docs/memory/ui/explorer-narrow-screens.md
