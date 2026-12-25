---
name: file-box-says-types-and-size
description: A form's file box says beside it which types and what size it takes, and the browser refuses a file at the box before anything is sent: product forms, custom forms, applications, a member's form
module: file_box, product_form_uploads
---

## Where does a visitor read which file a form takes?
- Under the box, before the upload: "PDF, JPG or PNG, up to 10 MB"; a box that takes any file says the size alone, "Up to 10 MB" (#20280). Before, only the refusal after the upload said it.
- Boxes: product forms (cart and express order, designed and classic), custom forms (designed, classic, a newly generated layout), the correction page of an application (`application_fix.php`), a submitted form edited on its Form Item View page, comment attachments and a volunteer's documents ([[file-box-comments-volunteers]]).
- More than six names (`PG_FILE_BOX_NAMES`): five and "and 3 more types"; the refusal names them all. `jpg`/`jpeg` are JPG, `doc`/`docx` Word.

## Where do the types and the size come from?
- `includes/fn/file_box.php` (`require_once`, not in the manifest). `pg_file_box_for_rule($rules)`: `pg_pfu_rule_extensions()` and `pg_pfu_size_cap()`; `pg_file_box_for_kind($kind)`: `pg_coll_image_types()` for an image field, else any. The server's check reads the same functions, so a new limit goes there, never into the line.
- The size is also held to `request_max`: with an 8 MB file limit and an 8 MB request it is "7.9 MB". Figures round down (`pg_file_box_size()`).
- An `accept` the designer wrote is not in the line: the server does not check it.

## What does the browser refuse?
- `assets/js/pg_file_box.js`, printed only where a box carries `data-pg-file-box` (types, max, total, the translated sentences; `pg_file_box_inject()` in `get_page_content.php`). Type, size, HEIC in a picture box, and the files of the form together over the request's limit.
- The text is an `invalid-feedback` with `role="alert"` before the line, named in `aria-describedby`, with "Remove the file" under it. It stands outside a wrapper a theme's script puts round the input (the shipped classic theme puts it inside a button).
- The form waits: a `novalidate` form through `setCustomValidity()` (its own script lists it with the other fields), any other through the script's submit listener, whatever the button: the cart's Update and Checkout carry `formnovalidate` and still send the file.
- Help only: no server check was changed, and without scripts the line still stands.

## What may a designer do with the line?
- Custom form: an element with `data-pg-file-line` (the palette's File upload block brings one, "Accepted files") takes the words of the nearest box (`pg_file_box_pairs()`) and keeps its tag, classes, place and hiding. Without one the line is added after the box at drawing; the stored design is never written.
- Cart and express order part: `^^__field_file_takes^^`; a part saved before it was gets the line at drawing (`pg_sw_cart_form_add_takes()`).
- CSS hook: `.pg-file-box-line`. A custom PHP layout made earlier is left as it is; the cart's and form's layout data hold `file_box` (attributes) and `file_line`.

## What of right-to-left pages?
- Types, sizes and file names are set apart with U+2068/U+2069 (`pg_file_box_apart()`), or "PDF, JPG" and "10 MB" would read turned round.

## What was left?
- The panel's upload boxes: other checks, not these functions.

Tests: `tests/file_box_test.php`. Related: docs/memory/platform/upload-limits-and-empty-post.md, docs/memory/commerce/product-form-upload-field.md, docs/memory/platform/heic-photo-refused.md, docs/memory/designer/form-field-errors-before-sending.md
