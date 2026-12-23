---
name: image-editor-canvas-save-kept
description: A canvas's Save into Files that cannot keep its layers says so: kept, why and why_text in the answer, the reasons (too_large, svg_picture, picture, no_versions, failed), the notice that stays
module: image_editor
---

## What does the save answer?
- `pg_image_editor_save_canvas()` (new, replace, copy) answers, beside what it did: `kept` (bool), `why` (`''` when kept) and `why_text` (`''` when kept, else the whole sentence in the person's language, with what helps).
- `why` is one of: `too_large` (the document is over the size a version takes, `pg_file_versions_doc_storable()`), `svg_picture` (a picture written inside an SVG layer), `picture` (a picture layer whose picture could not become a file), `no_versions` (the versions table is not installed here), `failed` (the version could not be written, another one came in, or it is no canvas document).
- The status stays `success`: the picture is written, only its layers and words are not kept.

## How does another caller get the reason?
- `pg_image_editor_canvas_keep()` still returns a bool; its last argument, by reference, takes the same `why`. `pg_image_editor_canvas_why_text($why)` gives the sentence.

## What does the person see?
- The editor stays open and says "The picture is saved, but its layers are not: …" as an error line that stays until the next action or its Close, in place of "Saved". A copy saved to Files from a channel and the sizes made by Resize say it too.

## Why?
- The answer of the keep was not read: a document over the limit, or with a picture inside an SVG, was written as flat pixels, its words left the translation, and the editor said "Saved". The layers were gone when the canvas was opened again.

Related: docs/memory/ui/image-editor-canvas-save.md, docs/memory/ui/image-editor-versions.md, docs/memory/core/picture-text-translation-store.md
