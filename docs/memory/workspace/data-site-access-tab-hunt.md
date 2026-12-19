---
name: data-site-access-tab-hunt
description: Bug hunt of a Data table's Site access tab (2026-12-18): the tab draws only the stored rules its Save keeps, a fixed value must fit its column; what read clean, what was left
module: data_site, data_site_tab
---

## What was fixed?
- A column deleted or retyped after it was chosen still counted in the summary card, the column list's state and the Advanced sub-lines, with no box or field for it: View read Open with nothing missing while the site saw no column.
- `pg_data_site_rules_drawn()` (`data_site_tab.php`) now keeps only what the tab shows, and so what its Save stores: seen/written ids of existing open kinds, a fixed value `pg_data_site_fixed_kept()` keeps (`data-site-fixed-stale.md`), a check's fields of its kind on a written column. Test: `tests/data_site_cols_test.php`.
- A fixed value its column cannot hold (a word on a number, a status that is none of its choices, a date not YYYY-MM-DD, money not in minor units) was saved, then every add from the site was refused on a column the visitor never sees.
- `pg_data_site_fixed_cells_check()` (`data_site.php`) runs each value through the row store's input check `ws_wtable_row_cells_input()` in `ws_wtable_site_save_check()`, so the tab and the API refuse it as `fixed:<id>` with the "A fixed value does not fit its column…" sentence. Test: `tests/data_site_test.php`.

## What read clean?
- The save: CSRF (`validate_token_field()`), manager only, revision (a column change moves it, so a save from a tab opened before is refused), levels 0 to 3 only on View and Add, people only at Named, the picker's reach both in search and save, captcha only at Add Everyone with a provider.
- Escaping of column, table and person names in the grid, the list, the folds and tooltips; the script sets text only with `textContent`.
- The script's twins (summary, set-ups, column state, sub-lines) against the PHP.

## What was left?
- A status column's fixed value is typed as its key in a plain text field; a select of its choices would spare the refusal.
- The tab was opened on a sandbox at 1,440 and 390 px, light and dark: no overflow, no script error; its look was not changed.
