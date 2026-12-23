---
name: image-editor-canvas-save-kept
description: A canvas's Save into Files that cannot keep its layers says so: kept, why and why_text in the answer, the reasons (too_large, svg_picture, picture, no_versions, failed), the notice that stays
module: image_editor_unkept
---

## What does the save answer?
- `pg_image_editor_save_canvas()` (new, replace, copy) answers, beside what it did: `kept` (bool), `why` (`''` when kept) and `why_text` (`''` when kept, else the whole sentence in the person's language, with what helps).
- `why` is one of: `too_large` (the document is over the size a version takes, `pg_file_versions_doc_storable()`), `svg_picture` (a picture written inside an SVG layer), `picture` (a picture layer whose picture could not become a file), `no_versions` (the versions table is not installed here), `failed` (the version could not be written, another one came in, or it is no canvas document).
- The status stays `success`: the picture is written, only its layers and words are not kept.

## How does another caller get the reason?
- `pg_image_editor_canvas_keep()` still returns a bool; its last argument, by reference, takes the same `why`. `pg_image_editor_canvas_why_text($why)` gives the sentence (`includes/fn/image_editor_unkept.php`).

## What does the person see?
- The editor stays open and says "The picture is saved, but its layers are not: …" as an error line that stays until the next line or its Close, in place of "Saved".
- Until a save keeps the layers the canvas counts as unsaved (`unkept` in `pg_image_editor.js`): the head says "Unsaved changes", Close asks before it drops them, and Save writes again with nothing changed.
- Save as a copy, Save to Files from a channel, the sizes made by Resize and the pages of "Open a design file" say it too, at their end.

## And a canvas sent to a channel or saved for a note?
- It says it on the screen that opened the editor, which has closed, in a sentence of its own: `docs/memory/workspace/canvas-sent-layers-word.md`.

## Why?
- The answer of the keep was not read: a document over the limit, or with a picture inside an SVG, was written as flat pixels, its words left the translation, and the editor said "Saved". The layers were gone when the canvas was opened again.
- PR #18794. Tests: `tests/image_editor_canvas_kept_test.php`, `tests/editor_save_keeps_window_test.php`.

Related: docs/memory/ui/image-editor-canvas-save.md, docs/memory/ui/image-editor-versions.md, docs/memory/core/picture-text-translation-store.md
