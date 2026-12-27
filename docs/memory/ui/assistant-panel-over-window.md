---
name: assistant-panel-over-window
description: The Assistant column while Site Settings or another modal panel dialog is open: it moves into the dialog, stays reachable, Escape and focus, Watch my screen, the docked width (#17366)
module: assistant_panel
---

## What happens to the column when a window opens?
- A modal `<dialog>` puts a backdrop over the page and makes everything outside it inert, the column too: with Site Settings open the column could not be clicked or typed into (#17366, the tester's "Deneme 02").
- Now `place()` in `assets/js/pg_assistant_panel.js` moves `#assistant_panel` into the top open modal `dialog.dialog` (`shown.bs.dialog`) and marks it `.pg-assistant-host`; it goes back to its place in `.software-container` at `hide.bs.dialog` (next turn, once Bootstrap has set `.hiding`) or a native `close`.
- Its scroll places and the field's caret stay through both moves: `assistant-column-place-kept.md`.
- An open dialog has no transform, so the column's `position: fixed` stays the screen's; inside the dialog it is above the backdrop and in the dialog's focus loop.
- Below 1200 px a window that a card of the column opened (Compare, "Apply 2 changes?") does not take the column in, and the column stays where it was (`data-pg-assistant-own`, set by where the last press was). Before, the column covered it, so on a phone "Apply all" asked behind the column and seemed dead.
- Below 1200 px a window that asks a question (`data-pg-question`: pgConfirm, ws-ask) never takes it in either: `assistant-column-behind-question.md`.
- Left alone: drawers (the bell's lies over the column's own edge), a dialog opened from inside the column, non-modal dialogs.
- The Workspace's flow layer (`.ws-flow-layer`) takes the column the same way: `flowLayer()` and `flowLayerEnd()` call `pgAssistantPanel.place()`. Docked, the layer keeps left of it; Escape in the column is the column's, never the layer's.

## How does it sit?
- From 1200 px, with the column open, the window keeps to the screen left of it: `.dialog.pg-assistant-host:has(> .pg-assistant:not([hidden])):not(.dialog-fullscreen)` gets `right` and a `max-width` of the column's width. Narrower, the column lies over the window's right edge as over the page; below 768 px it covers the window.

## Keys and focus?
- What the column opens over itself goes into the window too, and a press on the backdrop closes that part first: `assistant-column-floating-parts.md`.
- Escape inside the window is the window's: the column's own Escape handler does nothing while it is hosted, and Bootstrap gives the focus back to the window's opener. Outside one, the topmost thing first: `assistant-column-escape.md`.
- Close or the back arrow in a hosted column gives the focus to the last element it had in the window, else the window.
- On a phone the covering column stays open after the window closes; the window's opener is inert behind it, so the focus goes to the column's field (`hidden.bs.dialog`).

## And Watch my screen?
- `pg_assistant_watch.js` reads the window the column lives in ("Open dialog:" first); the column itself is still skipped. Secret fields stay "(not read)" as before (`workspace/assistant-screen-view.md`).

## What is not covered?
- With the column shut, the top bar's button is under the backdrop: the column is opened before the window, or from a part of the window that calls `pgAssistantPanel.open()`.

## Tests?
- `tests/assistant_panel_window_test.php`.

Related: docs/memory/ui/assistant-column-behind-question.md, docs/memory/ui/assistant-panel.md, docs/memory/ui/assistant-panel-talk.md, docs/memory/ui/settings-modal-layout.md
