---
name: converted-record-edit-link
description: Who sees the Edit link, the edit form and an incomplete record on a converted record page: the people its classic page shows them to; a hand-made record widget keeps its own rule
module: classic_record_shown, layouts, widgets
---

## Who may see and edit a record on a converted record page?
- Whoever the classic page lets: both ask `pg_classic_record_sees()` and `pg_classic_record_edits()` (`classic_record_shown.php`), so the two are equal by construction.
- Edit: staff; any member with "Allow registered user to edit"; the sender while the record is not complete or with "Allow submitter to edit"; the record's form editor. A form switched off keeps a complete record from all but staff and that editor, and its sentence is drawn.
- An incomplete record: its sender, the browser session that sent it, and staff, the form editor, or any member where members may edit. For others a public page answers as for a record that is not there (404), a page with "only the submitter may view" with its no-access message (200), as the classic page does. Someone who only watches it is one of the others.

## How does the widget know?
- The conversion writes `edit_by_members` and `edit_by_submitter` into the record widget (`pg_layout_widget_seed()`). They count only beside `classic_row`: a record widget made by hand draws Complete records alone and its Edit link opens the panel, as before.
- The Edit link is the classic one, the page's own address with `edit_submitted_form=true`; there the widget returns the classic edit form (`get_form_item_view()`). `edit_submitted_form.php` reads the rule from the page's type row when it saves.
- The Back button stands where the address carries `send_to`, as on the classic page. `pg_classic_record_widget_buttons()` gives all three: Back, Edit and the closed form's sentence.

## What was compared?
- Eight record pages, ten people, a complete and an incomplete record, classic beside converted: 160 cells, none differs (2027-01-02); the same with the forms switched off and after the editor's "Convert to design elements".

Related: docs/memory/designer/converted-record-own-layout.md, docs/memory/designer/converted-page-type-settings.md, docs/memory/designer/record-view-staff-preview.md
