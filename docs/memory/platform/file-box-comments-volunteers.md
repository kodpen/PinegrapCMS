---
name: file-box-comments-volunteers
description: The file boxes of comment attachments and volunteer documents say the types and the size they take and refuse a wrong file in the browser, as a site form's box does
module: file_box, volunteer_documents, widgets_comments
---

## What do these two boxes say and refuse?
- The same line and the same check in the browser as a site form's box ([[file-box-says-types-and-size]], #20408). Before, a comment's box said nothing and a volunteer's said "A PDF or a picture", so a HEIC or a GIF was refused only after it was sent.
- Comment form: "Up to 10 MB"; on a product's reviews "JPG, PNG, GIF or WebP, up to 10 MB" (`pg_file_box_for_comment()`, from `pg_review_photo_extensions()`, which `add_comment.php` checks).
- Volunteer documents: "PDF, JPG, PNG or WebP, up to 10 MB" (`pg_volunteer_doc_types()`, `pg_volunteer_doc_cap()`), then "Only you and the coordinators can open it."

## Where are they drawn?
- Classic comments block: `get_page_content.php`, both looks. Comments widget: `pg_file_box_draw()` after the form's bindings are applied; the design may hold a `data-pg-file-line` element, as on a custom form. `pg_file_box_draw($tree, $takes)` takes any design's boxes by the name they post; `pg_file_box_draw_form()` calls it for a custom form.
- Volunteer: `pg_volunteer_doc_form_html()`, in My Account and on the page of the e-mail link; `volunteer.php` calls `pg_file_box_inject()` itself, as it is no site page.

Tests: `tests/file_box_test.php`, `tests/volunteer_documents_test.php`. Related: docs/memory/commerce/product-review-photos.md
