---
name: post-cover-from-canvas
description: A canvas set as a post's cover in one card ("canvas:<message id>" in files): when it becomes a file and where, who presses it, texts inside a drawing told, the rules' 3D told when shut
---

## How does an assistant's canvas become a post's cover?
- One change, one card: kind `form`, field `files`, `{"<upload field>": "canvas:<message id>"}`, update and create. Until #22019 it took two proposals: a `file`, then its id. Code: `includes/workspace/change_cover.php`, the value in `change_picture.php` (`ws_cp_canvas()`).
- Why no chain whose second step takes the first one's file: `new:` names stand only in fields of ids, in some nine functions, and a chain asks for one record its steps hang on; a value needed none of it. `draft_post` writes no canvas into the draft: it proposes it for the draft on a card (`post-cover-every-road.md`).
- It works wherever a change is proposed: a talk, a channel, a task, Claude's answer, `workspace.changes.propose` over the API and MCP. There an id from `POST /files/drawings` works too. `forms.submission_create` itself still takes only a file uploaded for the field.
- The flow box "Write a post" gives no picture: it is one call without tools. A flow job may name a canvas message its person may read; its own made pictures (`m1`) are not taken here (`workspace-flows-assist-picture.md`).

## When does the canvas become a file?
- As the change is applied (`ws_change_covers_lay()` in `ws_change_apply()`, after the record's check, before the write), through the canvas's own save: a PNG with its layers, its words in the site's translation. The change then keeps the real file, so Undo works; the file stays in Files.
- A canvas nobody has looked at may be proposed. At the press the server draws it where it can; else nothing is written, the card waits and says why.
- A write that fails takes the new file away again.

## In which folder, and who presses?
- The folder of `POST /files/drawings` (`api_upload_folder_id`, else the top folder) or the form's own: the first one visitors may open and the person may add files to (`ws_change_cover_folder()`); with neither it is refused, at the proposal as at the save. The card's row "Saved in" names the folder.
- A new record's form is in `form_id` (kind `form`) or `form` (`record_new`); reading `form_id` alone refused a proposed canvas at the press (#22459).
- A person, every time (`ws_change_takes_canvas()`): no tier, leave, job or end of time applies it.
- Its name and small picture stand only on a card of the canvas's own channel; elsewhere "A canvas". The drawer of a flow's job asks each reader's own right (`assist-diff-record-picture.md`).

## Are the words on it checked?
- Texts inside a drawing (`<text>` of an svg layer) are counted, for a canvas and for a file of Files that was drawn from one: the card's row "Words in the picture" and a sentence for the assistant, which may write the canvas anew with `layers` `words`; the proposal follows the canvas. Nothing is refused.
- Limit: letters that are pixels (a photo, a 3D drawing, a flat picture) or outlines are not found, and nothing says so.
- `draw_canvas` says that a cover is always drawn with `words`; the default stays `one`. `draft_post` answers `cover`, the road to one, while the picture field is empty.

## When do its languages wait?
- From the save of a complete record on: `core/picture-text-record-rows.md`. A draft's when it is published.
- The server draws a cover with a picture layer (a 3D drawing) too, from a file open to visitors (`core/picture-text-auto-server.md`).

## What when 3D is asked for by the site's rules and is shut?
- `ws_talk_canvas_no_drawing()` told the reason only when the request named 3D. For a request about a post, a cover or a picture it now reads the content rules too, and offers a flat canvas drawing in its place.

Tests: `tests/workspace_change_cover_test.php`, `tests/picture_translation_records_test.php`.
Related: docs/memory/workspace/assistant-stored-picture.md, docs/memory/workspace/agent-canvas-save.md
