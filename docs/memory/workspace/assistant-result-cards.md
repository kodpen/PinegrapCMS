---
name: assistant-result-cards
description: The video's and the document's cards in a talk (AC7): write_document, what the work file keeps, Open, Send to channel, Draw again, Save as note
---

## Where are the cards built?
- `includes/workspace/assistant_talk_results.php`. `ws_talk_extras()` gives each answer `videos` and `documents` (`ws_talk_result_cards()`, one files query, only for work files that hold any); `results()` in `assets/js/pg_assistant_cards.js` draws them under the pictures, in the panel, the Workspace and the Artifact Canvas's tab alike.

## What is a video's card?
- From the work file's `videos` (`assistant-background-pieces.md`): the first frame (`<video preload="metadata">`, controls, muted), the file's name, "0:12 · 1.5 MB · MP4".
- "Open" (filled): the canvas the video was made of in the Artifact Canvas (`view_folders.php?file=<source>&canvas=1`); `ws_talk_piece_video_keep()` keeps `source` since AC7. A video kept before, or whose canvas is gone, opens its own window (`?file=N&window=1`).
- "Download" (quiet, the file as drawn), "Send to channel" (quiet): the File Manager's send with the video chosen (`?file=N&send=1`), as a picture's card. A document's card also has "Download as PDF" (`assistant-design-card.md`). "Draw again" (ghost): "Draw the video again in another way." in the writing box.

## What is a document?
- A text Pinegrap AI writes with its talk tool `write_document` (title, text in Markdown, at most 20,000 characters, `WS_TALK_DOCUMENT_MAX`); work row "Wrote a document". The tool tells it not to repeat the text in the answer.
- Kept only in the request's work file as `documents` (title cut to 120, the newest 4 a request; Pinegrap AI is told the title of one that made room, `ws_talk_document_note()`), never as a file or a row, until the person saves or sends it.
- Claude writes one with `POST /workspace/claude/requests/{id}/document` (`claude-talk-tools.md`), into the same work file. Either assistant reads a document back whole by its handle (`assistant-talk-cards-read.md`).

## What is a document's card?
- Its title with a document icon, its first lines (`ws_talk_document_lines()`: Markdown marks off, three lines, 220 characters), then "Save as note" (filled), "Send to channel" (quiet), "Open" (ghost, at the right).
- Open: a window that reads it, drawn from the server's `ws_render_body()` markup in note mode (`html`: headings and rules too).
- Save as note: a window with "A note is yours alone until you share it.", the title to change and the first lines; its "Save as note" runs `ws_note_save` (note_id 0, the person's own note); the toast "Saved to your notes." links "Open the note".
- Send to channel: a window with "The channel gets the document as a note.", the channels the person may write in (`ws_library_channels`), the title; its "Send" runs `ws_note_channel_write`, the Workspace's own "Write a note", so a document longer than a message (4,000) arrives whole. "There is no channel you can write in." when none.
- Neither writes anything before that last button; a refusal shows under the fields and the button can be pressed again. Both actions are the Workspace's, called through api.php with the person's own rights.

## Tests?
- `tests/assistant_result_cards_test.php`: the tool and its route, what is kept, the first lines, both cards and their addresses, the extras and the video's source, the script's buttons and actions, the words.
