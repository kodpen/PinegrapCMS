---
name: assist-diff-record-picture
description: The drawer ("See the difference") and the work card of a flow's job show the picture an upload field gets - site file, canvas, made picture, photo - by the reader's right on it
---

## Which pictures does the drawer of a record show?
- Every file a job's change gives an upload field, in the kinds `record_new` and `form`: a site's file, a canvas (`canvas:<message id>` or `file:<file id>`), a made picture (`m1`), a photo (`p1`). Before #22450 a canvas alone was left out of a new record's drawer, so a person approved a record without learning that it gets a cover; in a change of a stored record it stood as the words "A canvas" (#22437).
- A new record: a row a field in "The record to make", its label beside the small picture. A stored record: the tab "Files", old beside new, the field's label under each name.
- Under a name: the alternative text, a photo's credit, and while the change waits the texts that are part of a drawing (`ws_change_cover_words()`).
- A file that is no picture has a page icon, an emptied field no row.

## Who sees the picture?
- Each reader by their own right on the file (`pg_files_refusals()`); a canvas is asked of by the file its message carries.
- One who may not open it reads "A canvas" or the site file's name (the change's own text says it too) with "You may not open its folder.": no picture and no address in the markup. A deleted one says "Its file was deleted.".
- A canvas not drawn yet has its name without a picture: its file is a blank, which would read as the picture.

## Where is it?
- `ws_assist_picture_record_files()` in `includes/workspace/assist_picture_card.php`, called in `ws_assist_diff()` before any kind draws its drawer; the plan of the two sides is `ws_assist_picture_plan_files()`.
- A file is read by its id, never by the name in the change: a renamed file's name may be another file's by now.
- The work card's row asks the same way (`ws_assist_picture_sides()`, third argument true): a canvas alone, old beside new, is drawn there with its line. Before this it was drawn only beside a picture the job made. A site's own file stays in words on the row; the drawer shows it.
- The canvases of a page of cards are read in sets (`ws_assist_picture_canvases()`), and a job's pictures only where a change names one: ten cards ask as often as one.
- A video or a document has no such row: `ws_change_cover_refusal()` takes a canvas alone. One of several scenes shows the picture its file holds.

## Do the other kinds have the gap?
- No: a product's `images`, a page's `share_image` and a new page's places take no canvas, and their drawer names every file.

Tests: `tests/workspace_assist_picture_more_test.php`, `tests/workspace_flow_assist_record_new_test.php`.
Related: docs/memory/workspace/workspace-flows-assist-diff.md, docs/memory/workspace/post-cover-from-canvas.md, docs/memory/workspace/workspace-flows-assist-picture-fields.md
