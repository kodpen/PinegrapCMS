---
name: classic-form-list-filters-closed
description: A classic Form List View whose filter cannot be applied shows no record (page, directory, feed, sitemap, search index); its edit screen names the row and keeps the stored filter
module: form_list_filters
---

## What happens when a classic view's filter cannot be applied?
- A filter that cannot be applied closes the list: no record, its empty state, as the designed list does (`form-list-filters-fail-closed.md`).
- It cannot be applied when its field is not in the view's custom form (deleted, or the view points at another form) or its operator is outside the constants. A row with no field is blank and counts nowhere.

## Where is it decided?
- `pg_form_list_view_filters_closed()` (`includes/fn/form_list_filters.php`) counts the `form_list_view_filters` rows and asks `pg_sw_filter_sql_closed()`, the designed list's own helper. Only stored filters count: a visitor's browse filter never closes a list.
- Every path that reads those rows for records asks it: `get_form_list_view.php` (the records and the browse values), `get_form_view_directory_screen_content.php`, the feed in `get_page.php`, `get_sitemap_info.php`, `update_search_index.php`. A new reader asks it too; the test fails on one that does not.
- `includes/record_files.php` runs without `functions.php` and holds a copy: `pg_record_file_classic_list_shows()`. A record's file opens through the list when the list shows the record. A changed filter is changed there too (`tests/record_files_test.php` compares them).

## What does Edit Form List View show?
- The row stays on its stored field, marked "(incompatible — choose again)", with an amber line: the field is not in the form, no record is shown, choose the field again. An unknown operator gets the same.
- Saving something else on the screen keeps the filter as stored, so the list stays closed until somebody chooses again or deletes the row. A field that is neither in the form nor stored on this view is still refused.

## What was decided?
- Architect (2026-12-23): nothing is rewritten on upgrade; a dead filter stays stored and the list is closed until it is corrected. Refusing the field's delete was considered and turned down. No schema change.

## Where are the tests?
- `tests/form_list_view_filter_closed_test.php`; the designed list's: `tests/form_list_filter_closed_test.php`.
