---
name: assistant-column-floating-parts
description: Where a floating part of the Assistant column goes: floatHost() in pg_assistant_talk.js puts it above the canvas window, a dialog or a full screen; presses beside it and focus (#21283)
module: assistant_panel
---

## Where does a new floating part of the column go?
- Into `floatHost()` (`assets/js/pg_assistant_talk.js`) or, simpler, inside the column's own markup; never into `document.body`. A dialog the column opens may hang off the body: it enters the top layer by itself.
- `floatHost()` answers, in this order: the full-screen element when it holds the talk, else `pgUI.overlayHost(holder)` (the open `<dialog>` that holds the talk), else the body.
- `tests/assistant_floating_layers_test.php` lists everything the `pg_assistant_*.js` files may hang off the body; a new one fails it.

## Why is a higher z-index no help?
- The column stands in the Artifact Canvas (`.pgie-dialog`) or is moved into an open panel dialog (`assistant-panel-over-window.md`). Both are modal: they are in the browser's top layer, above the page at any z-index, and the page outside them is inert.
- Symptom (#21278): the line's menu and its emoji row opened behind the canvas window, could not be pressed, took no focus, and Escape did not close them. "Copy" without the clipboard API copied nothing there: its hidden field stood on the inert page.

## Why the full-screen element first?
- The canvas asks full screen for its box `.pgie`, not for its dialog; that box then lies over the dialog, and a part in the dialog's root is hidden again.
- Standing inside `.pgie`, the menu's buttons are left out of the editor's button reset (`.pgie button:where(…)` in `pg_image_editor.src.css`).

## What does a press beside an open part do?
- It closes the part alone. On the backdrop of the window the talk sits in, `pressOutside()` holds the click that would close that window and gives the talk a click instead, which closes the look's menus, the picker of assistants and the ring's box. The next press on the backdrop is the window's.
- It listens to `pointerdown`: the canvas's stage prevents the `mousedown` and keeps the focus, so neither `mousedown` nor `focusout` tells a part of a press there. The picker of assistants listens to `pointerdown` too while it is open.

## What was already right?
- The look's menus, the picker, the ring's box and the "/" list stand in the column's markup. Titles are the browser's own; Bootstrap 6 puts a popover or tooltip whose container is the body into the closest open dialog itself.
- The Page Design Studio's Assistant tab is another script (`designer_ai.js`): its menus stand in its own panel, and the canvas opened there shows no Assistant tab.

Related: docs/memory/ui/pg-ui-adapter.md, docs/memory/ui/assistant-panel-over-window.md, docs/memory/workspace/assistant-talk-line-bar.md, docs/memory/ui/image-editor-assistant.md
