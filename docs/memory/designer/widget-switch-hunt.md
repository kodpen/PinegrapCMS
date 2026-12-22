---
name: widget-switch-hunt
description: The widget switch of the designer's Options panel read in the running designer: two faults opened as issues, what read clean, what was left
---

## What was found?
- #17712: the first opening of a comments or custom form widget may stay at the top of the panel. `_sdWidgetSwitchOpen()` scrolls smoothly, and the lists that arrive meanwhile redraw the panel at the scroll it had then. An instant scroll holds.
- #17713: with two copies of one widget on a page, an element clicked in the second copy is framed in the first, and the switch selects the first placement. Both copies draw one layout with the same ids: `_findCanvasEl()` and `PGWidgetSwitch.placement()` take the first. Only the placement's own options (style, classes, name) differ between copies.

## What read clean?
- Part to widget and back (right widget, pressed side, one dashed mark on the canvas and in the Overview, same tab and scroll): every kind the bakery template places, the account widgets, booking, menu, language, tag cloud and ad regions, the recent comments, and each of the ten parts of a Data widget's chart.
- A widget inside a shared component. A widget inside a widget: its parts go to the inner one, its placement to the outer one.
- Undo and Redo of an edit on the widget's side keep the memory. A duplicate, a delete, a cut and paste, a part moved out of the widget and another page start without one; a moved widget keeps it.
- Another canvas width while the widget is shown; the panel's search; the 390 px drawer, open and closed; long names (ellipsis, full name in the title); light and dark.
- Enter and Space on the switch. Delete there deletes the selected element, as on every button of the panel (`_sdShortcutKeydown()` leaves out text fields only).
- The content level has no row and no memory. In view mode (the page open in another tab) the right column is hidden, so there is no switch.

## What looks like a fault and is none?
- After a quick change of page the dashed mark is missing for part of a second: the canvas is still being drawn, and the end of the drawing sets it.

## What was left?
- A widget row picked in the Overview under the second copy; two real accounts on one page (only two tabs of one account were tried); a Data widget with rows of a real table.

Related: docs/memory/designer/widget-switch-in-options.md
