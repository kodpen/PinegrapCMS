---
name: list-table-quick-edit-hunt
description: Bug hunt of list table quick edit (2026-12-18, includes/fn/list_table_edit.php, pg_list_table_edit.js): what was fixed, what read clean, what was left
module: list_table_edit
---

## What was fixed?
- The other cells an answer draws again (`pg_list_table_edit_answer()`) now carry their field's stored `value` (and a searching field's `text`) from the row's `data-pg-edit-value`. Before, a Pages type change that turned the site map off drew the Site Map cell empty while its field still opened on "Yes", and a later "Yes" counted as no change and was never saved. Users and contacts, which redraw the whole row, gain the same.
- `paintCell(cell, view, keepTyped)`: a cell redrawn because another cell of its row was saved keeps a value the person typed but has not saved; it is saved against the new stored value when left. The edited cell itself still takes the server's value.
- Pages: a folder move redraws the Style cell ("Default: <the folder's style>" follows the folder): `pg_page_quick_redrawn_columns()`.
- Pages: a page that left the view shows its new folder's name without the picker's non-breaking-space indentation (`pg_page_quick_out_of_view_html()`); the Site Log line too.
- Pages: Form Name no longer refuses a name its form widget's pages share (`pg_page_quick_form_name_taken()`), as Edit Page since #15050.
- Tests: `tests/list_table_quick_edit_hunt_test.php`.

## What read clean?
- Rights: each write checks the page's folder and the destination's (`check_edit_access()`), Style only for staff, type only when the user may set both types, a select value outside the offered options refused by `pg_list_edit_parse()`.
- Switches: searchable, comments and site map go through `pg_page_bulk_decide()`/`apply()` (tag cloud, SEO stale but for comments, site map off on noindex or an unlisted type), as Modify Selected; a draft keeps its folder; Workspace, Recycle Bin and Drafts are never offered.
- A deleted page answers `not_found`; the same value writes and logs nothing.
- Keys: Enter/Shift+Enter, Escape, Ctrl+S, F2 and the textarea and multiselect keys behave as `list-quick-edit-keyboard.md` says.

## What was left?
- `page_bulk.php` and `edit_page.php` were held by open PRs (#16292, #16277) and not changed.
- A type change does not add or remove fields in other cells (Style, form cells): their editability is drawn on the next load.

Related: docs/memory/ui/list-table-quick-edit.md, docs/memory/ui/list-table-quick-edit-pages.md
