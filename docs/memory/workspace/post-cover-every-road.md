---
name: post-cover-every-road
description: A post asked for with a cover ends with its draft and one card whichever tool the assistant takes - draft_post given a drawn picture, a drawn picture's file id in files, what each tool's answer says
---

## What did a cover asked for with a post end in before?
- Five sentences asking for the same thing gave three ends (#22256): a draft and a card; a draft and "I cannot make a cover"; no draft, as `draft_post` was given the file `draw_picture` made and the form's route refused it. The model met the road that works (`post-cover-from-canvas.md`) only after a draft with an empty field.

## What does draft_post do with a picture its form cannot take?
- The form's route takes only a file uploaded for that field. Any other value of an upload field (a drawn picture's id, `canvas:<message id>`, a picture of Files, an address or a name of this site) is taken out before the write (`ws_change_cover_apart()`), so the draft is always written.
- Then the tool itself proposes the picture for the draft (`ws_change_cover_propose()`, through `ws_ai_propose_change()`): one card, the same checks, nothing set without the press. A second `propose_change` for that draft adds to the same card.
- A picture the person may not use, or an address of another site, is not proposed: the answer says so and tells how to draw one.
- A person who may not change that home's posts gets the draft and no card; the answer says who may.
- The API route that writes a draft for an application still refuses such a value.

## How does a form change take a drawn picture by its file id?
- `files` with the id of a picture with layers that lies in a conversation's folder is kept as the canvas `file:<id>`, no file yet (`ws_cp_value()`, `ws_change_cover_drawn()`). The person who asks and the one who presses must each open that file (`ws_files_opened()`): another person's talk is refused with the sentence of any file they may not use.
- As the change is applied it is copied with its layers into the folder a canvas goes to (`ws_change_cover_copy()`). Before, such an id was refused for everyone ("is not a file you may use here"), as a file of a private folder.
- One a browser has yet to draw is drawn by the server where it can; else nothing is written, the card waits and says to open it in the Artifact Canvas (seen on a sandbox without Imagick).
- It is pressed by a person every time, as a canvas is (`ws_change_takes_canvas()`); a write that fails takes the copy away.

## What do the tools' answers say?
- `find_post_homes`: `cover`, the road, where a home has an upload field. `draw_picture`: the draft first, then its id in `files`. A draft with an empty picture field: the same, with the picture this request drew last (offered, never proposed unasked). None of it is in the prompt, which is full.

Tests: `tests/workspace_post_cover_roads_test.php`, `tests/workspace_change_cover_test.php`.
Related: docs/memory/workspace/post-cover-from-canvas.md, docs/memory/workspace/workspace-ai-post-tools.md, docs/memory/workspace/assistant-stored-picture.md
