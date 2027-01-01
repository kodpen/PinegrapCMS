---
name: assistant-talk-canvas-hunt
description: The bug hunt of the Artifact Canvas Assistant's work over a photo (2026-12-22): what was fixed in the server's check and keeping of its steps, what read clean, what was left
---

## What was fixed?
- Steps that could not be kept (the request's work file not written) were told to the assistant as kept: the answer said done and the canvas did not change. `ws_talk_canvas_ops_keep()` answers the reason.
- A layer named by its name that two layers carry changed the first one, and was checked against the other's kind. Refused with their ids; a kept step carries the id.
- A text or a name the browser cut inside an emoji (200 / 80 units) left half a surrogate pair, and `json_decode()` refused the whole line. `pg_json_whole_letters()` (`includes/fn/json_whole_letters.php`, also `api.php`, the booking form and the image editor) drops the half, only when that is the error.
- A canvas of long Arabic or Japanese texts passed the outline's old limit and its line was refused: `WS_TALK_CANVAS_BYTES` is 256 KB.
- A free photo added with a look (blend, duotone) lost it on the way.
- Steps the canvas shows as done while they change nothing: `assistant-talk-canvas-checks.md` (a lock without `locked`, which unlocked; a font or alignment it lacks; a fill on a line).

## What read clean?
- Who may change the canvas: only the asker's own open request, only an answer to a line this editor sent (`designer/canvas-answer-runs-on-sender-only.md`); nothing is saved until Save, whose conflict check is `ui/image-editor-canvas-save-conflict.md`.
- A layer deleted meanwhile: a row "Not done", the rest go on. Undo takes the answer's steps back together.
- A photo: size, background, scene and look refused at the call (#17223). A call past 60 steps or six photos is refused whole.
- `ai_state` is MEDIUMTEXT: the larger outline fits.

## What was left?
- In the editor's own files, as `bug` issues: the outline does not say a layer is locked or hidden (#17728); an answer runs with the scope of the last line sent, on the scene open by then (#17729).
- An image's `h` without `w` changes nothing (its height follows the width).

Related: assistant-talk-canvas.md, assistant-talk-canvas-checks.md, ui/image-editor-assistant-picture-hunt.md
