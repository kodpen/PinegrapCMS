---
name: board-tone-dots-phone-sheet
description: The column menu's eight colour dots on a phone's bottom sheet: why presses missed or chose a neighbour (an overflowing row panned the sheet sideways), how the row fits now (#15069)
---

## What did the user see?
- On a phone, a channel's Board, the column menu ("⋯" on a column head, opened as a bottom sheet): under "Colour" a press on a left dot did nothing and a press on a right dot chose a colour further left (issue #15069).

## What was the cause?
- The sheet draws the dots 30 px with 10 px gaps after a 12 px indent: 322 px. The sheet's row holds 314 px at 360 px and less below, so the row overflowed.
- `.ws-cb-menu.ws-cb-sheet` has `overflow-y: auto`, which makes x scroll too: below about 344 px the whole sheet scrolled sideways (at 320 the eighth dot was cut off). A press that moved a little panned the sheet instead of pressing, and a panned sheet left the dots shifted from where the finger aimed.
- Not the cause: the click handler (each dot closes over its own tone), a part laid over the row, the hit areas; Chromium's phone emulation at 360 px pressed each dot right because the 8 px overflow still sat inside the sheet's padding.

## How does the row fit now?
- Sheet rules only (`backend.src.css`, `.ws-cb-sheet .ws-cb-tones`): no indent, `max-width: 310px`, `justify-content: space-between`, `gap: 4px`; the dots keep 30 px (`flex: none`). From 360 px the gaps are 10 px as board H drew; narrower they shrink, 4.9 px at 320, and the sheet no longer scrolls sideways.
- The desktop menu keeps 18 px dots, 8 px gaps and the 12 px indent.

Related: docs/memory/workspace/workspace-board-depth-drawing.md
