---
name: assistant-studio-made-cards
description: What an assistant makes from the Page Design Studio's Assistant tab (canvas, video, document, live page): where file and card stand, who draws, Claude's routes
---

## What can be made from the Studio's Assistant tab?
- A canvas (with free photos), a video of one, a document and a live page, by Pinegrap AI and by Claude (Claude makes no video anywhere, `../api/api-makes-media.md`).
- Pinegrap AI's tools are the talk's own, run as in the talk (`ws_ai_studio_as_talk()`), and come only through `load_tools`: "canvas", "picture" (a video), "document", "live_page". A page request without them is sent 33 tools as before.
- A picture for the page itself stays `draw_picture`, `place_photo` or `draw_illustration`; `find_photos` is one tool for both.
- The canvas tools name no 3D draft there (`from_studio` in the row): a draft of the Studio is for the page (`../designer/studio-assistant-3d-drawings.md`).

## Where does it stand?
- The file lies in the folder of the person's own talk with that assistant. The card is the talk's (`pgAssistantCards.under()`), under the request's card and never in it, for the person who asked alone; the panel and the Workspace show it under the same line. "Open" and "Send to channel" open a new tab.
- A request that failed after it made something shows it under its reason. One stopped with Stop shows nothing: its talk has no answer's line either.
- A line asked elsewhere names what was made ("1 design · 1 live page") with "Open in Workspace"; a canvas's own line in the talk is left out, as in the talk.
- A change of an older canvas makes no second card: the tab reads the older card again.

## Who draws what the server cannot?
- This tab too: `assets/js/pg_assistant_pieces.js` comes with the designer part `ai`. While an answer has something to be drawn (`records.drawing`) `watchPieces()` asks every four seconds (`assistant_channel_sync`, the talk's id) and reads the cards again when a piece is in. "Your open tab draws it. Keep this page open: ..." stands under the card for a video.
- `ws_ai_studio_made()` gathers cards, what waits and what was given up.

## Why do the cards keep their node?
- The list is drawn anew at each step of a running request. `placeRecords()` puts back the node of cards whose content did not change, so an open Download menu and the progress of a file being drawn outlive it (without it both were lost every 1.5 seconds).

## Which routes does Claude use?
- `/canvas`, `/canvas-photos`, `/document` and `/page` of `/workspace/claude/requests/{id}` take a Studio request. Its brief names them (`ws_claude_talk_tools_told()`), without `/work`, which the Studio refuses: the tab has a list of its own, and what Claude makes joins it.

## Which faults were met on the way?
- On a phone "Save as a draft post" ran past the card's edge: a card's button wraps now. Escape in a window also closed the column behind it.
- `draw_canvas` did not tell the canvas's file id, which `make_video` asks for in the same answer; it does now, in every window, and so do `read_canvas` and `edit_canvas`.

Code: `includes/workspace/assistant_studio_records.php`, `includes/fn/designer_ai_talk.php`, `assets/js/designer_ai.js`. Tests: `tests/assistant_studio_made_cards_test.php`.

Related: assistant-studio-records.md, assistant-windows-list.md, assistant-background-pieces.md, assistant-note-made-cards.md
