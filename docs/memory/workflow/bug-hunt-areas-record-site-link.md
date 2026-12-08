---
name: bug-hunt-areas-record-site-link
description: Bug hunt of the site's "Edit record" link into the designer (record_site_link.php): what was read, the binned collection fixed, what reads clean
module: record_site_link
---

## What was read?
- `includes/fn/record_site_link.php` whole: the address (`pg_rec_site_designer_url()`), when the site prints it, `?record=` and the record the designer opens; its callers (the "not live" strip and the form item view's pencil chip in `includes/fn/widgets.php`), `designer_screen.php`'s `openRecord`, the toast in `style_designer.src.js`, and the way back (`send_to`).

## What was fixed?
- A record of a collection whose form page is in the Recycle Bin: the toast still offered "Edit this record's content", and the Preview's read then answered "This item could not be found." (`pg_rec_edit_item()` reads a binned collection's items as missing). `pg_rec_site_open_record()` now answers null for a record marked `binned`, which `pg_rec_site_open_record_read()` sets from `pg_folder_binned()`; the Content tab already hid such collections. Test: `test_record_site_open_record`.

## What reads clean, and why?
- Way back to another host: `send_to` is urlencoded into the address; the designer's exit takes it through `pg_safe_back_url()` and Save's redirect through `pg_safe_redirect_path()`, both refuse `//host`, `/\host`, control characters and a foreign host.
- Escaping: the strip and the chip print the address through `h()`; the toast's title through `esc()`.
- A record of another collection, or a page without a form item view of it: null (`pg_rec_content_record_pages()`). A deleted record: the `forms` row is gone, null. `?record=` that is not a plain positive number: 0.
- A `?page=` the person may not open: the designer falls back to its first tab, and the record opens only if that page shows its collection; rights are the record's own (`pg_rec_edit_may()`), as in the Content tab.

## What was left?
- Nothing open. The site link itself is still printed for a record of a binned collection where a site page draws one; the designer then opens without the toast, which is harmless.

Related: docs/memory/designer/record-write-site-link.md, docs/memory/workflow/bug-hunt.md
