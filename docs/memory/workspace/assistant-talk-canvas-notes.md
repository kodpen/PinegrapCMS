---
name: assistant-talk-canvas-notes
description: The notes pinned on the Artifact Canvas that a talk line carries in its outline: their shape, limits, refusals, and how both assistants are told
---

## What is a note?
- A row of the outline's `notes` (`canvas` of `assistant_talk_send` / `_attach`, place `canvas`; no other route takes it): `n` a whole number 1-999, each once; `text`; `scene` (a name of `scenes`; left out or '' is the open one); one place: `at` [x, y], `box` [x, y, w, h] or `layers` [ids]. With `at` or `box` also `layer`, the topmost layer there, left out when there is none.
- Limits (`assistant_talk_canvas_notes.php`): `WS_TALK_CANVAS_NOTES` 20 a line, `WS_TALK_CANVAS_NOTE_TEXT` 500 characters (code points, blanks joined and trimmed, not UTF-16 units). The outline's 256 KB holds them too.
- With notes the scope kept is `canvas` and `chosen` 0, whatever was sent. `notes` null or [] is none.

## What is refused?
- The first note that cannot be taken refuses the line; nothing is cut or dropped. "Note N …":
- "could not be read. Please remove it and pin it again." (number, no or two places, no numbers, an area with no size, `layer` beside `layers`); "has no words. …" (only blanks); "is longer than 500 characters. …"; "has a character that cannot be sent. …" (a control character; a tab or a new line becomes a blank).
- "is outside the canvas. …": a point or any side of an area past `origin`…`origin` + size, after rounding; the edge itself is on it.
- "is on a layer that did not go with the message. …" (gone, or past the outline's 200); "is on a scene that is no longer on the canvas. …"; "is on a layer of a scene that is not open. …" (the outline holds the open scene's layers only, and a copied scene shares their ids).
- Without a number of its own: "At most 20 notes can go with one message. …", "Two notes have the number N. …", "The notes on the canvas could not be read. …".

## How are the assistants told?
- `ws_talk_canvas_parts()`, the same for both: the places as lines of the `canvas` block (data); last, the words in a `canvas notes` block, said to be the person's request. A `<<<` in them is made harmless by `pg_ai_data_block()`.
- `ws_talk_canvas_notes_beside()`: the answer's language and the tool groups are chosen by the words too.
- Later turns, `read_talk`, Claude's `/talk` and a reply to the line carry "Note N on the canvas: …" under the line's words.
- 20 full notes are about 2,500 tokens, told whole.

## A line with notes and no message?
- Stored with the words "3 notes on the canvas" (`ws_talk_canvas_notes_body()`, the sender's language), so search, unread, edit and copy meet no empty line. Search and copy do not find the notes' own words. An edit to nothing is refused as for any line.

## Where are they kept?
- `data/assistant_talk/notes-<message>.json`, written by `ws_talk_canvas_keep()` even when nobody was asked (an assistant off, too many waiting), gone when the message is deleted. No table.
- On the sent line (`ws_talk_view_lines()`) as `notes`: the same fields and `name`, the layer's name when sent (the first of several). A line without notes has no key.
- `canvas-<message>.json`, the outline for 48 hours: an edited line whose run starts over (`ws_edit_hold_release()` empties `ai_state`) is told the canvas again; before, it lost it (`ws_talk_canvas_told_of()`).

## What does the editor do?
- It says the same refusals before anything is sent; the bar, the marks, the chips: `ui/image-editor-assistant-notes.md`. "Go on" carries no notes.
- `origin` [x, y] of the outline (left out at 0, 0): the canvas's top left among the layers' places. A cropped photo's layers keep the whole picture's places, so without it a note on the crop read as outside the canvas. Both assistants are told it as a line of the block.

## Tests?
- `tests/assistant_canvas_notes_test.php`; `tests/image_editor_notes_test.php` gives the server what the editor sends.

Related: ui/image-editor-assistant-notes.md, assistant-talk-canvas.md, assistant-talk-rules.md, ui/image-editor-assistant.md
