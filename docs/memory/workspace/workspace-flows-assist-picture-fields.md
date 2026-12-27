---
name: workspace-flows-assist-picture-fields
description: A flow's assistant job puts its picture or photo beside a product - in a record's upload field, as a page's share picture, on a new page, in a file's place; the version, the credit, a deleted upload
---

## Which fields beside a product's take a job's picture?
- `files` of a record (kinds form, record_new) and `share_image` of a page: `change_picture.php` (`assistant-stored-picture.md`). While a job's change is checked their value may be `m1` or `p1` (`ws_cp_id()`, `ws_cp_job_picture()`); any other change is refused as before.
- `pictures` of `propose_page` (kind page_new): picture place => picture. The tool names the places (`picture_places`, `ws_assist_picture_places()`); one that shows a record's own picture is none. The alternative text is the picture's, unless the change gives words for the place.
- `picture` of a file (kind file): the file keeps its id, name and address and holds that picture. `assist_picture_file.php`.
- `pictures` and `picture` stand under `job` in `ws_change_types()`: only a job's change may set them.

## What happens at the apply?
- As in `workspace-flows-assist-picture.md`; the public file goes into the top folder "Photos", a product's into the products' folder. The file put on a record or a page is then asked of as any file is (`ws_change_check()` again).

- One change may give a job's picture to one upload field and a canvas (`canvas:<message id>`, `post-cover-from-canvas.md`) to another. `ws_change_apply()` puts the pictures first and lays the canvas over them; laid only when there was no picture, the canvas's field was written empty and lost the file it held. Such a change waits for a person, so it has no Undo.

## How is a file's picture replaced?
- A still JPG, PNG or WebP the person may edit; not a design file, not an ERP document. The picture is drawn into the file's own format; see-through becomes white in a JPG.
- What it held is kept as a version. The change names both by the bytes' SHA-1, and the Undo puts back the version with that sum; gone from the versions, it says so.
- A photo's author and licence are added to the file's description as a second field of the change, so the Undo takes them back too. No room in 255 letters: it waits and says so, nobody's words are cut.
- The next picture takes the earlier photo's credit out where it stands at the end word for word as the last applied change wrote it (`ws_assist_picture_credit_before()`). Words somebody wrote on, or a photo put as a public file of a product, stay.

## What about a visitor's upload?
- A press that deletes it for good waits for a person every time, also under "Applies" (`ws_change_deletes_upload()`). The card's row and "See the difference" say that it is deleted (`ws_cp_told()`).

## Does Undo work?
- A file, a page's share picture, a new record and a new page: yes. A record's upload field: when the old file was not deleted.

Tests: `tests/workspace_assist_picture_more_test.php`.

Related: docs/memory/workspace/workspace-flows-assist-picture.md, docs/memory/workspace/assistant-stored-picture.md, docs/memory/workspace/workspace-flows-assist-made.md
