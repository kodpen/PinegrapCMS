---
name: claude-talk-canvas-third-run
description: Claude's three canvas trials run again on the dev site after #16537 (2026-12-19): what drew, and the three faults given out (a picture of Files, the tab-drawn card, the window shift)
---

## What drew?
- Run on the dev site on 2026-12-19 with the live routine (1280 wide, dark), after #16537. All three drew.
- Price list asked on the Products list: an A4 card with a line under the title and rows in boxes with round corners.
- Product picture asked on a product's edit screen: the circle came filled, the card with round corners.
- Open canvas, Assistant tab: seven steps applied (a strip, a card with round corners, a picture of Files, a text centred in a box of the card's width); "Undo" took all seven back.

## Which faults were given out?
- Architect (2026-12-19, agent channel message 3858), all three to one coordinator.
- A design drawn in a talk refuses a picture of Files that an open canvas step accepts: `canvas_ai.php` edits with `ws_canvas_write_file_resolver($channel, false)`, the open canvas steps read with `ws_talk_canvas_file_reader($asker)`. Rule: in an assistant talk both ways read the asker's Files with the same reader, for both assistants; a channel's rule does not change.
- The card picture a panel tab draws in the background does not place texts where the canvas shows them: a text centred in a 204 px box stood at the box's left edge (x 840 for 883), a centred name 25 px right of centre, right-aligned prices up to 8 px apart. Cause not measured. Target: the picture a tab draws equals what the canvas shows.
- The canvas window shifts up when an answer arrives in a long talk (`dialog.pgie-dialog`, `scrollTop` 251 seen; a short talk does not show it).
  - Cause: the talk's live region (`div.visually-hidden`, `aria-live`) is `position: absolute` inside `.pg-assistant-talk`, which is `position: static`. It does not scroll with the list, stands thousands of pixels below and gives the dialog (`overflow: hidden`) a scrollable area; scrolling the new line into view scrolls the dialog too.
  - Fix: the scroller is the region's containing block, or the region leaves the scroller.

## What still waits?
- The list's order: "the first 8 on this screen" again came in the API's default order; it waits for the screen block's `Sort:` step (`assistant-screen-block.md`).
- Free photos for both assistants (`claude-talk-canvas.md`).

## Where does it stand?
- The three faults are not fixed in the code on 2026-12-19. The PR of each corrects its line here; the last removes this section.

Related: docs/memory/workspace/claude-talk-canvas.md, docs/memory/workspace/assistant-talk-canvas.md, docs/memory/workspace/assistant-design-card.md, docs/memory/workspace/assistant-background-pieces.md
