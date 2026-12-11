---
name: record-write-site-link
description: The site's link into the designer on a record (RW6 of writing a record on its page): the designer address, ?record= opening the record with "Edit content here" on, who gets the link
module: record_site_link
---

## What is it?
- A record page's "Edit record" (the "not live" strip, `record-view-staff-preview.md`, and the record's edit chip) opens the Page Design Studio on that page with the record chosen in "Preview as" and "Edit content here" on. "Open the record" (`edit_submitted_form.php`) stays as the second link.

## Which address?
- `pg_rec_site_designer_url()` (pure, `includes/fn/record_site_link.php`): `edit_system_style.php?id=<page_style>&page=<page>&record=<forms id>&send_to=<site address>`; '' when an id is missing. The designer's exit goes back to the site page.
- `pg_rec_site_designer_link($user, $page_id, $record_id, $back)`: the address, or '' unless the page is a page of a visual design (not in the bin) the person may change in the designer (`pg_rec_site_link_shown()`: `pg_designer_page_access()` is `edit`). Read once per page per request.

## What does the designer do with ?record=?
- `designer_screen.php` sets `openRecord` from `pg_rec_site_open_record_read()`: the record (a collection's `forms` row), its first Title field, the active page's widgets. `pg_rec_site_open_record()` (pure) answers `{page_id, sid, id, title}` only when the page has a form item view of the record's collection (`pg_rec_content_record_pages()`) and the person may edit it on its own screen (`pg_rec_edit_may()`); else null.
- A collection in the Recycle Bin gives null too: the Preview's read answers missing for its items (bug hunt, #14592). A shared component opened alone gets none.
- The core, once the editor is up, drops `record` from the address and shows a toast with the record's title and the button "Edit this record's content"; the button calls `_pgPagesHost().openRecord()`, as a row of the "Content" tab does (`record-write-content-tab.md`). A change that waits for approval leaves the bar's "Open the record" instead of the switch.
- Why a button: the Preview is a window of its own (`window.open`), which the pop-up blocker lets open only inside a click; opened on load it met the blocker.
- A record the page's view filters leave out (the strip's case) is not drawn by the Preview: it draws the default record and says so, with the switch off, as for a "Content" row (sandbox, 2026-12-05).

## Where does the site print it?
- `pg_rec_site_record_link($record_id)`: the link for the page a visitor's request draws (`pg_rendered_page()`) and the signed-in person; '' in the designer's own Preview, which registers no page.
- The "not live" strip (`pg_sw_record_staff_preview_strip_html($edit_url, $designer_url)`): "Edit record" opens the designer, "Open the record" the panel's screen; without the designer link "Edit record" is the panel's screen as before.
- The form item view's own pencil chip (`_render_system_widget_form_item_view()`): the designer link, titled "Edit record", else the panel's screen ("Edit the record"). One link a chip, so the panel's screen stays in the strip, the designer's "Open the record" (a change that waits) and the list views' chips, which keep the panel's screen.
- A design template's own Edit button (`^^__edit_url^^`, staff only) gives the chip's link: `pg_rec_site_edit_url()` (pure); the panel's screen in the designer's Preview.
- Why: `__edit_url` was always the panel's Edit Submitted Form screen, so a design's own Edit button never reached the designer (#15067). Architect (2026-12-11): it follows the RW6 rule, not new behaviour.

## Which test guards it?
- `tests/record_site_link_test.php`: the address, when it shows, the record opened, the parameter, the editor's wiring; `test_record_site_edit_url` (the template's Edit button), `test_staff_preview_strip_designer_link` in `tests/record_view_staff_preview_test.php`.

Related: docs/memory/designer/record-edit-in-place-overview.md, docs/memory/designer/record-write-content-tab.md, docs/memory/designer/record-view-staff-preview.md
