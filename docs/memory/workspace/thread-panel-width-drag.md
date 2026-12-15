---
name: thread-panel-width-drag
description: Dragging the discussion panel edge: one width write a frame, one measure a drag, --ws-thread-w not inherited, rows out of sight skipped while dragging
---

## How does the edge follow the pointer?
- `pointermove` only keeps the last `clientX` and asks for one animation frame; `dragApply()` writes `--ws-thread-w` once in that frame. Letting go (`endResize()`) applies the last move at once and keeps that width in the `ws-thread-w` localStorage key.
- The widest the panel may be (`main.root.clientWidth - CENTER_MIN`) is measured at `pointerdown` and passed to `applyWidth(px, max)`; keys, the window's resize and opening a discussion still measure each time.
- `applyWidth()` does not write a width already set. Limits unchanged: panel 320 px (`THREAD_MIN`), channel 420 px (`CENTER_MIN`); double click and Home go back to the usual width; no drag on a phone.

## Why is --ws-thread-w registered with @property?
- `@property --ws-thread-w { syntax: '*'; inherits: false; }` in `backend.src.css`. Only `.ws-app.ws-thread-open`'s `grid-template-columns` reads it.
- An inherited custom property set on the Workspace root made the browser work out the style of every element under it, both message lists included, on each write. A test keeps every other `var(--ws-thread-w` out of the stylesheet: a rule under `.ws-app` reading it would get the initial value.

## Why are rows skipped while dragging?
- `.ws-pane-messages > .ws-msg` carries `contain-intrinsic-size: auto 3rem` (the browser remembers each row's last height); under `.ws-app.ws-thread-resizing` the rows get `content-visibility: auto`. Only the rows in sight are laid out at each width; the others keep their height, so neither list moves and a list at its newest line stays there.
- When the drag ends the class goes and every row is laid out once at the new width.

## What did it measure?
- Sandbox, 1656 px window, a channel and a discussion of 260 messages each, edge swept 360 px, a move every 16 ms (issue #15526). Before: median 300 ms between two redraws of the columns, longest 550 ms; style recalculation took most of it. After: median 17 ms, longest 67 ms; dark and light the same; at 320 px and at 980 px too.
- The two open-ended costs left are the layout of the rows in sight and the conversation timeline's `scrolled()` frame after a list scrolls (`workspace_conversation_timeline.js`).

Related: docs/memory/workspace/message-parts-narrow-column.md, docs/memory/workspace/workspace-ui-notes.md
