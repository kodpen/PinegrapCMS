---
name: studio-assistant-drawing
description: Drawing of the Studio's Assistant tab (2026-12-11, in git at 52b0856fee): which board belongs to which step SA1 to SA13, what it fixes for the tab, the writing box, proposals, checks, the Console
---

## Where is it?
- Removed once built (`workflow/drawing-leaves-repo.md`); in git at `52b0856fee` under `docs/memory/designer/studio-assistant-drawing/`: `assistant.html`, `assistant.css`, `drawing.css` (the editor's chrome, the frame drawing's file as it stood at `592ad1f18a`), `assistant-dark.jpg`, `assistant-light.jpg`. The editor is dark in both pictures.
- Drawn by the architect for plan `studio-assistant` (`designer-assistant-overview.md`); the owner's words: `workflow/decisions-made-product-204.md`.
- Rendered with a browser's headless screenshot at scale 1 and a 1592 px window; `#light` on the address gives the light sheet.

## Which board belongs to which step?
- SA1: A (the tab in the frame, the start), D3 (refusals), D4 (240 px, Claude). SA2: B2, D1's list and "Go on". SA3: D1's Context, D2. SA4: B1. SA5, SA6: B3, B4's set. SA7: the check's line of B3, C1's "On the page". SA8: C1, C4. SA9: C2, C3. SA10: B4's picture. SA11: A's wide row. SA12: A's link, B2's recipe line. SA13: C1's "Fix what was found". E lists every part with its words.

## What does it fix for the tab?
- The right column's tab holder reads Options, Design, Assistant; under 300 px the first two are their icons.
- First row "Context": a 4 px bar, the percentage, a chevron; opened: Conversation, Pages read, Recipes, Tools and the button "Compress".
- Then the scope as one segmented control (Selection, Page, Whole design; narrow: Design) and a line naming what a request touches.
- The start: "What shall we change?", rows in two columns, the wide row "Build the site from a description", the link "Recipes: how a good page is made".

## What does it fix for the writing box?
- One rounded box at the tab's foot: chips of attachments, the text, then a row: "+", the assistant's name with a caret, the ring, Send as a round filled button (Stop beside it while a request runs).
- "+" opens "Upload a file" (Ctrl+U), "Choose a file", "Choose a folder". The ring opens "Today", "This month", "Context", each a bar, its restart and a percentage.

## What does it fix for the conversation?
- The person's words as a filled bubble at the right, attachments over it; the assistant's as plain text.
- The work's list: a framed list of one-line steps, a tick, a turning mark for the one running, its figure at the right.
- A proposal is a card: head with the count, its lines, the check's line (green "Checked in the browser · 14 clicks, no errors", amber "Not tried in a browser"), then "Apply" filled, "Compare", "Dismiss" quiet at the right. A whole design's card has "Apply all" and "Review"; a picture's "Place", "Edit in Artifact Canvas", "Draw again".
- One filled button a card, and one at a time in the tab's view of a request.

## What does it fix for checks and the Console?
- "Check this page" answers with two lists, "On the page" and "In the browser", then "Fix what was found" and "Open the Console".
- The permission is a card in the conversation: "Let the assistant use the Console?" with "For this session" filled, "This time", "No". After it a quiet line "The Console is allowed for this session · Take it back".
- The assistant's lines stand in the Console's list with its mark; the list's head has "Stop".

## What are the new parts?
- The Context row, the ring and its popover, the scope line, attachment chips, the work's list, the proposal card with a check's line, the permission card. Each is built from `--sd-*` values; none joins the Design examples screen, which holds the panel's look, not the editor's.

Related: docs/memory/designer/designer-assistant-overview.md, docs/memory/designer/designer-right-column.md, docs/memory/workflow/designer-sheet-rules.md
