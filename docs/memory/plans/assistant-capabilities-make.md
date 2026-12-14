---
name: assistant-capabilities-make
description: Plan assistant-capabilities, steps AC6 to AC8 in detail: a piece drawn in the background by the server or an open panel tab; the video's and the document's cards; the close-out
priority: 6
---

## AC6: who draws a piece the assistant makes?
- `canvas.html`, board C. Owner (2026-12-14): the server where the host can, else an open panel tab in the background, for pictures and other pieces too (`workflow/decisions-made-product-234.md`).
- The same two ways as a translated video (`workflow/decisions-made-product-195.md`, `core/picture-text-animation-video.md`, `platform/ffmpeg-host.md`): the server draws frames and joins them with the host's ffmpeg where `proc_open` and ffmpeg are there, inside that file's limits; else the piece waits for a browser.
- New here: any open panel tab of the asker draws a waiting piece, not only the canvas. A small script loaded with the panel's Assistant asks, while the column is open or a request of the talk runs, whether a piece waits; it draws it off screen with the canvas's own drawing code and posts the result once, as an agent canvas's picture is posted (`workspace/agent-canvas-picture.md`).
- Only the asker's own tab draws their piece; nothing waits on another person's browser.
- The work list says which: "The server is drawing · 124 / 300 frames" or "This tab is drawing · 124 / 300 frames", and "Waiting for an open panel tab" when neither can; the piece is kept waiting 24 hours, then the request ends with "Not drawn: no panel tab was open."
- A video keeps the server's limits (450 frames, 60 seconds, 256 MB) on both ways.

## AC6: what must not be skipped?
- Search first: where the translated video chooses its way and where a browser posts a picture back; the talk's pieces use those and add no third way.
- The background script runs nothing while no piece waits and the column is shut; its poll is the talk's own (AT4), never a timer of its own.
- A tab closed mid-drawing leaves the piece waiting; another takes it.
- `tests/assistant_background_piece_test.php`: the way chosen; the limits; a piece of another person never offered; the 24 hours.
- `workspace/assistant-background-pieces.md` is written.
- Screen check: a video drawn by the server and one by the tab, each with its progress line; the waiting line.

## AC7: what are the cards?
- Board C. A video's card: its first frame, name, length and size; the foot "Open" (filled, opens it in the Artifact Canvas), "Send to channel" (quiet), "Draw again" (ghost).
- A document's card (a text the assistant wrote: a report, a letter, a list): its title and first lines; the foot "Save as note" (filled), "Send to channel" (quiet), "Open" (ghost, opens it to read in a modal).
- "Save as note" makes a Workspace note of the person with the document's text; "Send to channel" opens the Workspace's own send with it chosen. Neither writes anything before the person presses the last button there.
- The document is kept with the answer's line, not as a file, until it is saved or sent.
- `tests/assistant_result_cards_test.php`; `workspace/assistant-result-cards.md` is written. Screen check: both cards in the panel and the canvas tab, light and dark, 1440 and 390 px; each button's result.

## AC8: what closes the two plans?
- By the architect. `workspace/assistant-talk-overview.md` is written as the cluster's start file: the decisions that bind, which file holds each part, what was left out (an application or model assistant in a talk, a talk of three, a delete of the history).
- The PR body names the one `[NEW]` line: "Added one private talk with an assistant across the panel, the Studio, the Artifact Canvas and the Workspace."
- `plans/assistant-talk-drawing/` leaves the repository (`workflow/drawing-leaves-repo.md`): `assistant-talk-drawing.md` moves to `ui/` with the commit that last held the sheets. Both plans' files are deleted.
- The Design examples screen holds every part the steps built first (`ui/look-design-examples.md`).
