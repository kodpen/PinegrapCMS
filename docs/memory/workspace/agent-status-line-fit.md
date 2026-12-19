---
name: agent-status-line-fit
description: How the agent status lines under a message drop the word of "since HH:MM": one ResizeObserver for every box, read all then write, held while a panel edge is dragged
---

## How is a line fitted?
- `claudeStatesFit(lines)` (workspace.js, module level) takes `ws-claude-tight` off every line that has a "since" word, then reads every label's `scrollWidth` against its `clientWidth`, then marks the cut ones: one layout for all lines, not one a line. A tight line drops the word; the time stays, the whole phrase in its title (`agent-progress-note.md`).

## Who calls it?
- `claudeStateNode()` hands each box to `claudeStatesWatch()`: one shared ResizeObserver for every box on the screen; the boxes resized in a frame are fitted together. A box taken off the page is reported at size 0 and unobserved, so the observer keeps no removed box.
- Once the panel's font has loaded (`document.fonts.ready`) each box is fitted again.

## Why not one observer a box?
- Before #16561, each box had its own observer and fitted its lines one by one (class off, read, class on): every line forced a layout of its own. In a channel where nearly every message has a status line, a width change of the discussion panel cost a forced layout per line per frame, and ~240 ms after release with 320 lines at 4x CPU.

## What happens while a panel edge is dragged?
- `claudeStatesHold(true)` at the resizer's `pointerdown` keeps the boxes resized; `claudeStatesHold(false)` at release fits those still on the page once. A line keeps its word or its cut until then (`thread-panel-width-drag.md`).
- Tests: `tests/workspace_claude_states_fit_js_test.php`.

Related: docs/memory/workspace/agent-progress-note.md, docs/memory/workspace/thread-panel-width-drag.md
