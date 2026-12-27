---
name: assistant-stored-picture
description: An assistant gives a stored post (kinds form, record_new) or a stored page (kind page) a picture by a file's id - who may use the file, what the card shows, what becomes of the old one, undo
---

## How does an assistant give a stored post or page a picture?
- `includes/workspace/change_picture.php` (`ws_cp_*`), loaded by the kinds that write it; `changes.php` holds only the catalogue's lines.
- A post: `files`, an object of upload field name => file id, in the kinds `form` and `record_new`; in `form` also `canvas:<message id>` (`post-cover-from-canvas.md`) and a picture drawn in a talk (`post-cover-every-road.md`). Written by `pg_submitted_form_set_upload()`, as the Edit Submitted Form screen and the Site API do. "" takes the file off; a required field cannot be emptied, only an undo may.
- A page: `share_image`, a picture file's id, for the page's own `og:image` in `page.page_meta_tags`; the address is `pg_og_image_from_file_row()`'s. "" takes it off, and the design's picture or the share card is used again.
- A picture inside a page's content is changed in the Page Design Studio; the kind's guide says so.

## Which files may be used?
- One the file window offers that person (`pg_picker_where_for()`), asked again of the person who presses: not in the bin, not a design file, not another record's upload, a note's or a channel's file, not 0 bytes, still there.
- One sentence naming only the id refuses all of these, so it does not tell which files exist.
- An upload field marked as a picture (collection kind `image`) takes jpg, jpeg, png, gif, webp. A form has no other setting for kinds, a size or several files: nothing else is refused, as on the screen.
- A share picture is a kind `og:image` takes; an SVG or a PDF is refused.

## What does the card say?
- The old and the new file side by side with their names: `changePictures()` in `workspace.js`, `fileChange()` in `pg_assistant_cards.js` (`pictures()` there draws what the assistant made). A picture of another site is named, never loaded.
- What happens to the old file: one from the library stays; a visitor's upload is deleted, as on the screen, and then the change cannot be undone, which the undo says.
- The card of a flow's assistant's job and its "See the difference" say the same (`ws_cp_told()`).
- A file in a folder closed to visitors: they will not see it; the folder stays closed. Tried: the file's address sends a visitor to the login before and after it is put on a public post (2026-12-26).
- The `og:image:*` tags that describe the old picture leave with it, named on the card; every other tag stays.

## When is a proposal stale, and what does undo do?
- Only the fields it names count: another upload field or meta tag may change in between.
- Undo puts the old value back, the `og:image:*` tags included, unless the old file is gone, renamed or in the bin.
- A change that replaces or takes off a visitor's upload the save deletes for good is asked of a person every time, and its card says it cannot be undone (`ws_change_deletes_upload()`, agent_tiers.php). A library file replaced can be undone.
- A change step of a flow does not take these fields (`ws_scheduled_change_fields()`): what happens to the old file is read on the card. The drawer's quick edit has no input for them.

Related: docs/memory/workspace/product-pictures-card.md, docs/memory/designer/designer-meta-tags.md, docs/memory/designer/record-media-field-share-image.md
