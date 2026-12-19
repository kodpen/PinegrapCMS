---
name: thread-panel-width-drag
description: Dragging the discussion panel edge: one width write a frame, nothing restyled on .ws-app, rows held out of layout after the first drag, agent lines fitted at release, measurements
---

## How does the edge follow the pointer?
- `pointermove` only keeps the last `clientX` and asks for one animation frame; `dragApply()` writes `--ws-thread-w` once in that frame. Letting go (`endResize()`) applies the last move at once and keeps that width in the `ws-thread-w` localStorage key.
- The widest the panel may be (`main.root.clientWidth - CENTER_MIN`) is measured at `pointerdown` and passed to `applyWidth(px, max)`; keys, the window's resize and opening a discussion still measure each time.
- `applyWidth()` does not write a width already set. Limits unchanged: panel 320 px (`THREAD_MIN`), channel 420 px (`CENTER_MIN`); double click and Home go back to the usual width; no drag on a phone.

## Why is --ws-thread-w registered with @property?
- `@property --ws-thread-w { syntax: '*'; inherits: false; }` in `backend.src.css`. Only `.ws-app.ws-thread-open`'s `grid-template-columns` reads it.
- An inherited custom property on the Workspace root restyled every element under it on each write. A test keeps every other `var(--ws-thread-w` out of the stylesheet.

## Why does nothing on .ws-app change while dragging?
- The old `.ws-app.ws-thread-resizing { cursor; user-select }` set inherited properties on the root: adding and removing the class restyled all ~22,000 elements of two heavy lists (890 ms of the 1.2 s release frame at 4x CPU). The class is gone; a test keeps it out.
- The resizer carries `.ws-thread-dragging`: its `::before` is a fixed cover over the page with the col-resize cursor, which also keeps iframes from taking the pointer. Text is not selected because `pointerdown` calls `preventDefault()`.

## Why do rows stay out of the layout after the drag?
- `.ws-pane-messages > .ws-msg` carries `contain-intrinsic-size: auto 3rem`; `holdRows()` marks every row of both lists `.ws-msg-held` (`content-visibility: auto`) at `pointerdown`, only rows not yet marked. The marks stay: letting go writes no row and lays nothing out; a row out of sight keeps its remembered height and is laid out when it comes into sight (scroll anchoring keeps the view still). A row drawn later is not marked. A hovered or focused row loses the mark (`held-row-tool-bar.md`).
- Laying every row out at release, or a few a frame after it, costs too much: un-skipping a row restyles its whole subtree (~3 ms a row at 4x CPU).
- The browser's find in page (Ctrl+F) and `scrollIntoView` lay out a held row; `@media print` sets held rows visible. The legacy `window.find()` does not search held rows; nothing in the panel uses it. A held row's `innerText` is empty; `readableText()` lays out its own copy.

## What else waits for the release?
- The agent status lines are fitted once at release (`agent-status-line-fit.md`); `drawJump()` writes the arrow's attributes only when they change.

## What did it measure?
- #15526 setup (plain rows, 260 each): before 300 ms median between redraws, after 17 ms median, 67 ms longest.
- Heavy setup (#16561): sandbox 1656 px, channel and discussion 200 rows each (agent status row on 4 of 5, polls, tables, code, pictures, link cards), 360 px sweep, a move every 16 ms, CPU 4x slower, four runs.
- Before: press 134–164 ms, longest gap during the drag 67–116 ms (a width frame ~60–66 ms), release frame 1,150–1,350 ms.
- After: first press ~126 ms (marking 400 rows), later presses 26–34 ms; longest gap 58–84 ms, one outlier a run, a width frame ~45–55 ms (paint ~13, layout ~11, style ~7, prepaint ~5); release frame 35–57 ms; frames after it under 32 ms.
- The 50 ms longest-gap target was not met at 4x: what is left is painting and laying out two full panes of heavy rows in sight. Dark and light the same; 320 and 980 px reached.

Related: docs/memory/workspace/held-row-tool-bar.md, docs/memory/workspace/agent-status-line-fit.md, docs/memory/workspace/message-parts-narrow-column.md
