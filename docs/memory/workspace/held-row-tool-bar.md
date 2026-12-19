---
name: held-row-tool-bar
description: A message row held out of layout after a panel edge drag loses its mark when hovered or focused, so its hover tool bar is not clipped (#16648)
---

## Why was the tool bar cut off after a drag?
- `holdRows()` marks every row `.ws-msg-held` (`content-visibility: auto`) at the first drag of the discussion panel edge and the marks stay (`thread-panel-width-drag.md`).
- `content-visibility: auto` always applies paint containment, which clips a row's overflow. The hover tool bar (`.ws-msg-tools`, `top: -1rem`) rises above the row, so its top strip was cut and took no pointer, in both lists, until reload (#16648).

## What does a row do now?
- `releaseRow()` in workspace.js, a delegated `pointerover` and `focusin` listener on the Workspace root, removes `.ws-msg-held` from the row the pointer or the focus comes into. Not while a drag runs.
- The mark is not put back on leaving: the next drag marks the row again, and `holdRows()` skips a row holding the focus (`:not(:focus-within)`), so a keyboard user's tool bar stays whole through a drag.
- The ⋯ (More) menu and the context menu open outside the row (`ctxHost()`), so they were never clipped.
- `backend.src.css` is unchanged: the fix lives in the script only.

## Does it keep the drag fast?
- Yes. Only rows hovered or focused since the last drag are unmarked, so a later press marks a handful of rows instead of none.
- Measured on a sandbox at 1440 px, CPU 4x slower, channel and discussion 50 rows each in view (tables, code, lists), a 300 px sweep: longest gap between frames first drag 67–100 ms, later drags 17–33 ms, the same before and after the change (frames are counted in 16.7 ms steps).

## How is it tested?
- `tests/workspace_thread_resize_js_test.php`, `test_workspace_thread_resize_js_row_released_on_hover_and_focus`: kept while dragging, lifted on hover and focus, the next drag marks only the row left, a focused row stays unmarked.

Related: docs/memory/workspace/thread-panel-width-drag.md
