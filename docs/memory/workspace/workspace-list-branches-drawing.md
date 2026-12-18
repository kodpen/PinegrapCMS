---
name: workspace-list-branches-drawing
description: The drawing of the Workspace list with discussion branches and one "Chats" section (workspace/workspace-list-branches-drawing/): its boards, which step builds which line, what was not drawn
---

## Where is it?
- `docs/memory/workspace/workspace-list-branches-drawing/`: the sheet `list-branches.html` (seven boards, their numbered change lists, two tables), `list-branches-dark.jpg` and `list-branches-light.jpg`. Labels and lists are Turkish.
- Each board is a page of its own (`today.html`, `new-list.html`, `new-states.html`, `new-unread.html`, `new-phone.html`, `part-branch.html`, `option-section.html`), drawn with the product's stylesheets by relative path and `board.css`; `?theme=dark` or `?theme=light` picks the theme. The main menu shows from 1200 px, so a board is opened at that width; the sheet cuts it to the list's 256 px.
- The sample is the owner's own list of 2026-12-18. Owner: "Kanalının altında (pano 2)" (`workflow/decisions-made-workspace-80.md`). The plan: `plans/workspace-list-branches.md`.

## Which board shows what?
- 1: today's list, for the difference (pins A to E). 2: the same list in the new order (lines 1 to 7).
- 3: the states: marks, the open discussion, "{n} more discussions", a shut branch, a row pointed at, the keyboard's focus, a channel not joined, "Chats" shut, "Site visitors" (lines 8 to 16).
- 4: Unread (lines 17 to 19). 5: a touch screen at 300 px (lines 20, 21).
- 6: the branch three times enlarged, its measures, and the menu of "Channels +" (lines 22 to 26, the wheel).
- 7: the way not chosen, discussions in a section of their own (lines 27, 28). Nothing of it is built.
- The tables: the sections today and new; each part's rule, the new words, what does not change.

## Which step builds which line?
- WL1: 2, 3, 8 to 14, 17, 18, 20 to 25. WL2: 1, 4 to 7, 15, 16, 19, 26.

## How does a step use it?
- It opens the picture first (`Read` shows a JPEG) and builds its lines as drawn, in the drawing's words (`workflow/screen-follows-drawing.md`). Its "Screen check" ticks each number: built, or why not.
- `board.css` has two parts: "The Workspace list's new rules" are the product's and move into `backend.src.css`; "Only for the drawing" stays behind.

## What was not drawn?
- A branch in a subgroup and the compact density: the same branch, its row 4 px lower than a channel's row.
- "Show less", the list drawn while the Workspace is off, the Channels heading's "+" for a person who does not manage groups: in words in the plan's two screens files.

## Where is it once the plan has closed?
- The close-out step deletes the folder and names here the commit that still holds it (`workflow/drawing-leaves-repo.md`).

Related: docs/memory/plans/workspace-list-branches.md, docs/memory/workspace/workspace-menu-list.md, docs/memory/workflow/drawing-is-real.md
