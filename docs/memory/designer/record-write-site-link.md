---
name: record-write-site-link
description: The site's link into the designer on a record (RW6 of record-write-on-page): the designer address, ?record= opening the record with "Edit content here" on, who gets the link
module: record_site_link
---

## What is it?
- A record page's "Edit record" (the "not live" strip, `record-view-staff-preview.md`, and the record's edit chip) opens the Page Design Studio on that page with the record chosen in "Preview as" and "Edit content here" on. "Open the record" (`edit_submitted_form.php`) stays as the second link.

## Which address?
- `pg_rec_site_designer_url()` (pure, `includes/fn/record_site_link.php`): `edit_system_style.php?id=<page_style>&page=<page>&record=<forms id>&send_to=<site address>`; '' when an id is missing. The designer's exit goes back to the site page.
- `pg_rec_site_designer_link($user, $page_id, $record_id, $back)`: the address, or '' unless the page is a page of a visual design (not in the bin) the person may change in the designer (`pg_rec_site_link_shown()`: `pg_designer_page_access()` is `edit`). Read once per page per request.

## What does the designer do with ?record=?
- `designer_screen.php` sets `openRecord` from `pg_rec_site_open_record_read()`: the record (a collection's `forms` row), its first Title field, the active page's widgets. `pg_rec_site_open_record()` (pure) answers `{page_id, sid, id, title}` only when the page has a form item view of the record's collection (`pg_rec_content_record_pages()`) and the person may edit it on its own screen (`pg_rec_edit_may()`); else null. A shared component opened alone gets none.
- The core, once the editor is up, drops `record` from the address and calls `_pgPagesHost().openRecord()`, as a row of the "Content" tab does (`record-write-content-tab.md`): a change that waits for approval leaves the bar's "Open the record" instead of the switch.

## What is left for the site side?
- The strip (`pg_sw_record_staff_preview_strip_html()`) and the form item view's chip (`pg_sw_add_edit_chip()` in `_render_system_widget_form_item_view()`) live in `includes/fn/widgets.php`, held by another open PR when the designer side landed: they print `pg_rec_site_designer_link()` as "Edit record" with "Open the record" beside it, the panel's screen alone when the link is ''.

## Which test guards it?
- `tests/record_site_link_test.php`: the address, when it shows, the record opened, the parameter, the editor's wiring.

Related: docs/memory/designer/record-edit-in-place-overview.md, docs/memory/designer/record-write-content-tab.md, docs/memory/designer/record-view-staff-preview.md
