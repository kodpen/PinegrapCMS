---
name: workspace-menu-row-touch
description: On a touch screen (hover: none) a channel or Direct messages row of the Workspace list always shows its "⋯", 28 px, beside its marks; the pin is hidden (#16042)
---

## What does a touch screen show on a list row?
- No hover there (`@media (hover: none)` in backend.src.css): every `.ws-side-has-tools` row, channel or Direct messages, always shows its "⋯" beside its marks, 28 px wide inside the 30 px row, the name cut with an ellipsis before it. The pin is hidden: Pin and Unpin are in the "⋯" menu. A tap's sticky `:hover` does not hide the marks.
- Why: the "⋯" showed only on pointing, so a phone or touch laptop never reached a row's menu nor a Direct messages call (issue #16042).

## How was it checked?
- On a sandbox at 390 px with touch, light and dark: both rows 30 px with the "⋯" 28 px, a long name cut, a tap on a Direct messages row's "⋯" opens Voice call and Video call; at 1440 px nothing changed (pointing only).

Related: docs/memory/workspace/workspace-menu-rows.md, docs/memory/workspace/workspace-nested-controls.md, docs/memory/workspace/calls-call-back.md
