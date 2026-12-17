---
name: image-editor-canvas-save-conflict
description: The Artifact Canvas's Save over a canvas someone (an agent, a colleague) saved since it was opened: the version sent as after, the 409 conflict, the dialog's three buttons (#16055)
module: image_editor
---

## What does the editor send and get back?
- The open, restore and canvas save answers carry `version` (newest `version_no`, `pg_file_versions_newest_no()`); the editor keeps it (`fileVersion`), a copy beside it leaves it as it was. A canvas's replace sends it as `after`.
- `pg_image_editor_save_canvas()` refuses a replace whose `after` is not the newest (`pg_image_editor_canvas_stale()`, the agents' rule) before anything is written: 409 `conflict` with `newest` {no, by, mine, when} from the row (`pg_image_editor_canvas_conflict()`). No `after` (an older editor) saves as before.

## What does the person see?
- The editor keeps the work and asks "This canvas was changed after you opened it.": "Save mine as the newest" (sends the newer one's number; it stays in the versions), "Open the newer one" (asks once more with unsaved changes), "Cancel". The text names Save as a copy; no merge. Architect (2026-12-17), #16055.

## Why?
- The replace sent no version: a person who opened a canvas before an agent's edit wrote over it without a word (the edit stayed among the versions). The agents' writes are held since #16048 (`workspace/agent-canvas-keep-after.md`).
- A small window stays between the check and the write; an agent's keep landing there is refused by its own `$after`.

## Tests?
- `tests/image_editor_versions_test.php`: the stale rule, the 409 answer, the editor's lines (version kept, `after` with a canvas replace only, the buttons' order).
