---
name: assistant-talk-drawing
description: Drawing of the assistant talk (owner 2026-12-14, in git at 6bf738f1e0): five sheets, which board shows which screen, what it fixes for every place that shows the talk, what is not on it
---

## Where is it?
- Removed once built (`workflow/drawing-leaves-repo.md`); in git at `6bf738f1e0` under `docs/memory/plans/assistant-talk-drawing/`: `panel.html` (sheet 1), `studio.html` and `canvas.html` (sheet 2), `workspace.html` (sheet 3), `usage.html` (sheet 4), each with `-dark.jpg` and `-light.jpg`; `#light` on the address gives the light one.
- `talk.css` holds the layout of the talk's parts for the panel's look; `studio-chrome.css` and `studio-assistant.css` are the Studio drawing's files as they stood at `52b0856fee` (`designer/studio-assistant-drawing.md`).
- Drawn by the architect before the talk was planned; the owner chose on every sheet (`workflow/decisions-made-product-233.md`, `-234.md`). What was built from it: `workspace/assistant-talk-overview.md`.
- The boards' words are Turkish; the English of each is in its topic file. Where a board and the built screen differ, the screen is the reference.

## Which board shows which screen?
- Sheet 1, the panel's column (`assistant-panel.md`): B, C and I the column, its talk and the phone; C's Context row, about line, proposal card and link buttons; D the leave card, its quiet line and a result's card; E the commands; F the ring's popover; G the picker; H New conversation's mark row.
- `studio.html`: S1 the Studio's tab with the one talk and the picture's card, S2 the leave card there. `canvas.html`: B the Artifact Canvas's Assistant tab, C a piece drawn in the background and the video's and the document's cards.
- Sheet 3, the Workspace: B the group "Assistants" and the talk, C the card "Remember", D Channel info's group, E what a channel request is told. The sheet is behind what was built for B, C and D.
- Sheet 4: B "Use by person", C and D the right "May use assistants" and what a person with it off meets, E the dashboard's card.
- Board A of every sheet is the screen as it was before.
- A design's card and its Download were built with no board (`workspace/assistant-design-card.md`).

## What does it fix for every place?
- The panel's Assistant is a column stuck to the screen's edge on every board, never a card: a board that shows it alone shows a cut of it, with the screen's edge as the line at its right.
- One structure, the Studio tab's (2026-12-11): a head, the Context row, the about line, the talk, one rounded writing box. The panel, the Workspace and the canvas draw it with the panel's classes, the Studio with its own `--sd-*` values.
- The person's words are a filled bubble at the right; the assistant's are plain text at the left with no picture beside each line. Its picture stands once, in the writing box beside its name.
- A day line, then a place line when the place changes ("Orders", "Studio · Home page"). Lines asked in another place are one folded row, the place and the count of lines, that opens them.
- Cards keep one order: title, rows, foot. The foot's first button is the filled one, the second quiet, the third a ghost at the right; the foot wraps below 22.5rem.
- The writing box: "+", the assistant's picture and name with a caret (the picker opens upward), the context ring, the round Send that turns into Stop while a request runs.
- Under the box one quiet line: "Only you see this · type / for commands".

## What is not on it?
- A delete of the history: the owner chose the mark (sheet 1 board H).
- A proposal card on the canvas: steps go straight to the open canvas (`canvas.html` board B).
- Another person's lines, a typing line, a picture beside every answer, a second picker in the head.

## What was not drawn from the screen?
- The Artifact Canvas's frame was drawn from the presentations drawing at `592ad1f18a`, not from the running screen: the tab was built on the canvas as it runs (`image-editor-assistant.md`).

Related: workspace/assistant-talk-overview.md, assistant-panel.md
