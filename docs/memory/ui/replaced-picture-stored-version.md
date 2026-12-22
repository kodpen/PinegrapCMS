---
name: replaced-picture-stored-version
description: A picture replaced from the Artifact Canvas while a region stores ?v=… in its address (#17725): the save takes the version out of the stored regions; which places, which forms, what other doors do
module: image_editor
---

## What happens to a stored `?v=…` when a picture is replaced?
- Every save of the Artifact Canvas over a file ends in `pg_image_editor_record('replace', …)` (photo, canvas, SVG, animation, a restored version). It calls `pg_image_editor_versions_drop($name)` (`includes/fn/image_editor.php`), which takes the version out of the file's address in the stored content; `pg_version_assets()` then adds the file's new change time, for the editor and for every visitor.
- Places: the four contents the inline editor of a site page saves: page regions, common regions, a page's system header and footer. One LIKE per place on the file's name, on a replace only.

## Which addresses change?
- `pg_image_editor_without_version($content, $name, $path)`, pure: `src`, `href` and `srcset` values that name this file behind `{path}`, the install path, `/` or nothing, plain, HTML-escaped or percent-encoded. Only `?v=` (in a `srcset` also `&amp;v=`) with nine digits or more, the output's own form.
- Kept: `?v=2` written by hand, an address with its own parameters, another host, another file, `data-*` attributes, text.

## What did it look like before?
- An inline save stored the page's output, version included. The output leaves an address with a query alone, so after a replace the page and every visitor who held that address went on seeing the old picture, for up to a week.

## Is the region marked as edited?
- No: its user and time stay, as when a copy is put into the content (action `content`). A page's header or footer change goes to the audit trail, and the activity log gets one line with the number of regions. A region someone saves in the same moment keeps that save (the update asks for the content it read).

## What is left?
- A file replaced by another door (Edit File, an upload under the same name, Optimize) does not touch stored content: a stored version stays there until the region is saved again. Stamping such an address afresh in `pg_version_assets()` would cover every door.

Tests: `tests/replaced_picture_version_test.php`. Related: `image-editor-callers.md`, `platform/panel-picture-change-stamp.md`, `designer/responsive-images-replaced-file.md`.
