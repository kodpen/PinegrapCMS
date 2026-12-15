---
name: assistant-talk-drawing
description: Drawing of the assistant talk (owner 2026-12-14): five sheets, which board belongs to which step AT1 to AT13 and AC1 to AC8, what the drawing fixes for every place that shows the talk
priority: 6
---

## Where is it?
- `docs/memory/plans/assistant-talk-drawing/`: `panel.html` (sheet 1), `studio.html` and `canvas.html` (sheet 2), `workspace.html` (sheet 3), `usage.html` (sheet 4), each with `-dark.jpg` and `-light.jpg`. Open a sheet in a browser; `#light` on the address gives the light one.
- `talk.css` holds the layout of the talk's parts for the panel's look (sheets 1 and 2b); `studio-chrome.css` and `studio-assistant.css` are the Studio drawing's files as they stood at `52b0856fee` (`designer/studio-assistant-drawing.md`).
- Drawn by the architect; the owner chose on every sheet (`workflow/decisions-made-product-233.md`, `-234.md`). It leaves the repository with the plans' close-out (`workflow/drawing-leaves-repo.md`).
- The words on the boards are Turkish, as the owner reads the screen. The English text each has in `lang()` is in the step's file.

## Which board belongs to which step?
- Sheet 3 is behind its step files, which hold: board B (rows, composer, More menu, unread dot), C (an unanswered card) and D (the assistants listed).
- Plan `assistant-talk`. AT4: sheet 1 boards B, C (without the cards), I. AT5: sheet 1 boards E, F, H and C's Context row. AT6: sheet 1 board G and C's proposal card and link buttons. AT7: `studio.html` S1 and its notes. AT8: sheet 3 board B. AT9: sheet 3 boards C, D, E. AT10: sheet 4 boards C, D. AT11: sheet 4 board B. AT12: sheet 4 board E. AT1 to AT3 and AT13 draw nothing.
- Plan `assistant-capabilities`. AC1: sheet 1 board D's leave card and quiet line, `studio.html` S2. AC2: sheet 1 board C's about line and link buttons. AC3: board D's result card, `studio.html` S1's picture card. AC4, AC5: `canvas.html` board B. AC6, AC7: `canvas.html` board C.
- Board A of every sheet is today's screen, for the difference only.

## What does it fix for every place?
- The panel's Assistant is a column stuck to the screen's edge on every board, never a card: a board that shows it alone shows a cut of it, with the screen's edge as the line at its right. Only board A's drawer of today is a card.
- One structure, the Studio tab's (2026-12-11): a head, the Context row, the about line, the talk, one rounded writing box. The panel, the Workspace and the canvas draw it with the panel's classes, the Studio with its own `--sd-*` values.
- The person's words are a filled bubble at the right; the assistant's are plain text at the left with no picture beside each line. Its picture stands once, in the writing box beside its name.
- A day line, then a place line when the place changes ("Siparişler", "Stüdyo · Ana sayfa"). Lines asked in another place are one folded row "place · n satır" that opens them.
- Cards keep one order: title, rows, foot. The foot's first button is the filled one, the second quiet, the third a ghost at the right; the foot wraps below 22.5rem.
- The writing box: "+", the assistant's picture and name with a caret (the picker opens upward), the context ring, the round Send that turns into Stop while a request runs.
- Under the box one quiet line: "Yalnız siz görürsünüz · komutlar için / yazın".

## What is not on it?
- A delete of the history: the owner chose the mark (sheet 1 board H).
- A proposal card on the canvas: steps go straight to the open canvas (sheet 2b board B).
- Another person's lines, a typing line, a picture beside every answer, a second picker in the head.

## What was checked on it?
- Every sheet rendered in headless Chrome at scale 1, dark and light; the panel sheet's script passes `node --check`; no console error.
- Not checked: the Artifact Canvas's frame was drawn from the presentations drawing at `592ad1f18a`, not from the running screen. AC4's first act is to hold the board against the canvas as it runs and to tell the architect what differs.
