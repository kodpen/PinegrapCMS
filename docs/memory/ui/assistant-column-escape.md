---
name: assistant-column-escape
description: Escape in the assistant's windows (column, canvas, Studio) closes only the topmost dialog, menu or box (#21872); a class name of the assistant's CSS has one use (#21875)
module: assistant_panel
---

## What does Escape close when something stands over the Assistant column?
- The topmost thing only: the window, drawer, menu, list or box. The column closes with the next press, and never where it is docked (1200 px and wider).
- Symptom (#21872): the column closed too, or closed alone with its menu left on the screen. It happened only while the focus was on the page's `body`: a press on a box's plain text, or a focused button drawn again, leaves it there.
- `pg_ui.js` closes a dialog on `window`, after the column's own `document` listener, so the event is not yet `defaultPrevented` there. The column looks for `dialog[open]` itself (`windowAbove()`).

## How does a menu or box that lost the focus get the key?
- `pgAssistantTalk.escapeOpen(root, besides)` (`pg_assistant_talk.js`) hands Escape to the last open part in `root` and says whether it was taken. The column and the canvas (`Editor.escapes`) both ask it; a new floating part of the talk goes into its selector.
- A `.menu.show` drawn for good (the Design examples screen) takes no key and holds nothing back.
- Before, the canvas window closed with the talk's box open in it, and the Studio's side panel (below 992 px) closed under its ring's box or menus. The Studio has its own listener in `designer_ai.js`.

## Why was the "For this job" card in three narrow columns (#21875)?
- `pg-assistant-leave` named two parts: the card (`pg_assistant_cards.js`) and a row of the permissions given under the Context row, whose `display: flex` lay on the card. The row is `pg-assistant-leaves-row` now.
- `tests/assistant_escape_test.php` stops a class laid out in one of the assistant's sheets and named in another; the five that are the same part in both are listed there by name.
