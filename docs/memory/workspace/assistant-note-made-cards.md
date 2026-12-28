---
name: assistant-note-made-cards
description: What an assistant draws when asked in a note (picture, canvas, video, document, live page): kept in the asker's own talk, whose right it needs, what ends it, the note's link line
---

## What can be drawn from a note, and where does it stand?
- A picture, a canvas (with free photos), a video, a document and a live page, by Pinegrap AI and by Claude (Claude makes no video anywhere, `../api/api-makes-media.md`).
- A note stays text: the file lies in the folder of the asker's own talk with that assistant and its card stands there, under the line "Asked in the note ...". The note's answer ends with one link line, "Made in the talk of ... with ...: 2"; with proposals too, one line names both (`assistant-task-note-proposals.md`).
- The link opens nothing for another reader: the Workspace says the channel is not found (confirmed 1, 2026-12-25).
- The files answer another reader 403 and 404.

## How does it run?
- `ws_ai_note_made_run()` runs the tool as if the talk had been asked: the request's row with the talk as `channel_id`, the talk's line as `message_id` and no `note_id`. So everything after it is the talk's own code; a new kind of thing made needs only its name in `ws_ai_note_made_tools()`.
- The line is written with the first thing made and kept as `note_line` in the request's work file, `reply_message_id` with it: a run given up still shows what it made, and its reason stands on the line. A line under which nothing came goes with the answer.

## Whose right is it, and when is it asked?
- The asker's, at each call: they are of the team, may use the assistants, may still read the note, the note is not locked, the request is open. Claude's routes answer 403 with the reason, before a dry run ends.
- Again when a tab or the server brings a piece (`ws_ai_note_piece_refusal()`): a stopped run, the assistants' right or the right to add a video's file taken back end it with "Not kept: ...".
- The note deleted, unshared or its channel archived after the drawing was asked for: the piece is kept, since it lies in the asker's own talk.

## What may be read and changed from a note?
- Only a canvas or a live page made from that note for the same person (`ws_ai_note_drawn()`; the brief lists them with file and message_id). Others read the note's answer, so nothing else of the private talk is opened.

## Who draws what the server cannot?
- The asker's open tab, once the talk is open there: the notes screen itself draws nothing. It waits a day (`assistant-background-pieces.md`).
- "Draw again" and "Edit in Artifact Canvas" are the talk's own; "Draw again" asks in the talk, not in the note again.

## Which faults of the talk were met on the way?
- An open talk never read an answer again once its picture or video was drawn: the card kept "Drawing the picture…" until a reload. A line carries `drawing`, and the talk reads it again when nothing waits any more.
- The blank of a picture or a canvas had the drawn picture's address, so the browser kept it: a waiting one has an address of its own (`?v=p`, `?v=3p`), in the talk, a channel, a task and for a note.
- A canvas a basic member drew in their own talk never got its picture: the take asked edit access to the talk's folder, which they only read.
- A live page made in a talk was shown nowhere: it has a card with "Open page" (`ws_talk_page_cards()`, `livePage()` in `pg_assistant_cards.js`), without the data bridge of the channel's card.

Code: `includes/workspace/assistant_note_cards.php`, loaded by `ws_ai_cards_load()`. Tests: `tests/assistant_note_cards_test.php`.

## Does the next request hear of a document written before?
- Yes: the brief gives the newest two written from this note for the same person, with the same assistant (`ws_ai_earlier_documents()`), the newest up to 4,000 characters, the older by its start. A document stands on its card alone, so "make it shorter" had no text to work from.

Related: assistant-task-note-proposals.md, assistant-task-made-cards.md, assistant-background-pieces.md, ../plans/assistant-windows-same-tools.md
