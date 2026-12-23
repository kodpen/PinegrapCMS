---
name: designer-keyboard-focus
description: How Page Design Studio keeps the keyboard focus: over a redraw, in its windows and menus, on "?" and Enter, on a docked side panel; the focus ring value
---

## Why did the focus drop to the top of the page after a change in the Options panel or the Overview?
- Both write their markup again after each change, and the control with the focus went with the old markup. `_sdFocusHold(root, take, give)` is called before the markup goes: it notes the control and, once the batch is drawn, gives the focus to its new copy (#17927).
- Only after a key (`_sdFocusByKey`): a pointer press never moves the focus. A control that took the focus meanwhile keeps it.
- An option is found again by its label, tag and class (`_sdPropsFocusSig()`); when the element is gone, or nothing is selected, the focus goes to the Overview's row that Tab reaches.
- A new panel that redraws itself calls `_sdFocusHold()` in the same way.

## What must a new window or menu of the studio do?
- `var back = _sdWinKeep(win)` when it is added (parts: `K._sdWinKeep`): Tab stays inside, and `back()` in its close gives the focus to what opened it. A second argument `true` leaves Tab to the window itself.
- Its field takes the focus at once, never after a timer: a key pressed right after `N` (Delete) acted on the selected element while the note window was opening.
- Its Escape calls `preventDefault()` and `stopPropagation()`, or the studio's own Escape runs too.
- `showCtxMenu()` does it for every menu: opened by a key the first entry has the focus; arrows, Home, End, Enter, Space, Escape. Opened by the pointer it does not take the focus.

## Which key does what?
- `?` and F1 open the studio's Help, from the canvas too (`_sdHelpKey()`), heard in the capture phase: the panel's own shortcut list listens to `?` as well and opened under it.
- Enter in a one-line field of the right panel writes the value and stays in the field (`_sdEnterCommits()`). It hears the key as it bubbles, so a field that answers Enter itself calls `preventDefault()`. A button, a switch and a section head keep their Enter.
- On an Overview row Enter and Space select it; Up from the first row goes to `<body>`. The command palette is Ctrl+Shift+P; Ctrl+K is the panel's search.

## Which value draws a focus ring?
- `--sd-focus-ring` is a whole `box-shadow` value. `outline: 2px solid var(--sd-focus-ring)` is not valid and draws nothing: an outline takes `var(--sd-accent)`.

## Where does the focus go when a side panel is docked?
- To the edge strip's button of that panel (`_sdDockRailFocus()`). A docked panel is `visibility: hidden`, so its controls are out of the Tab order.

Test: `tests/designer_keyboard_focus_test.php`.
