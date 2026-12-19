---
name: data-site-fixed-stale
description: A Data table's stored fixed site value its column can no longer hold after the column's kind changed (#16560): the site skips it, the Site access tab names it as missing, Save clears it
module: data_site, data_site_tab
---

## What is a stale fixed value?
- A rule of the site access `fixed` whose column was given another kind after the Site access tab saved it: a word `abc` on a column now Number, "The moment it is added" (`now`) on a column now Text, the seconds (`elapsed`) on a column no longer Number, a column now of a kind the site does not write.
- Changing a column's kind (column menu → change type, `ws_wtable_column_retype()`) does not look at `site_rules`; nothing stored changes there.

## Which fixed values count?
- `pg_data_site_fixed_kept($fixed, $columns)` (`includes/fn/data_site.php`), one rule for the site and the tab: a column the table has, of a kind the site writes, `now` only on a date, `elapsed` only on a number, a constant only if `pg_data_site_fixed_cells_check()` (the row store's input check) takes it. It answers `kept` and `stale` (ids of columns the table still has, in the rules' order; a deleted column is not named).
- `pg_data_rows_fixed_cells()` and `pg_data_rows_fixed_elapsed()` read only `kept`; `pg_data_site_rules_drawn()` draws only `kept`. So the site sets exactly the fixed values the tab shows.

## What did it fix?
- #16560: after a retype, every add from a site page (`data_rows.php` add) was refused 422 `invalid` on a column the visitor never sees, and the tab showed nothing wrong; or the tab drew "Not fixed" while every add still wrote today's date into a Text column. Same gap #16524 closed on the tab's save only.

## How does the tab show it?
- A missing line per stale column in the summary card: "{name}: its fixed value no longer fits the column, the site does not set it; Save clears it", key `fixed`; the pill counts it, even with every level closed. The line opens "Fixed values".
- The card carries the names as `data-ws-site-stale` (JSON); the script's `summary()` takes them as its sixth argument (twin of `pg_data_site_summary()`'s `$stale`).
- While a stale value is named, Save is open and "Unsaved changes" stands at its left (`changed()` in `pg_data_site_tab.js`): the field is drawn "Not fixed", so a Save stores the rules without it and the line goes.

## Where is it tested?
- `tests/data_rows_write_test.php` (the pick and the token), `tests/data_site_cols_test.php` (drawing and the missing line), `tests/data_site_summary_test.php` (the PHP and script twins with stale names).

Related: docs/memory/workspace/data-site-writes.md, docs/memory/workspace/data-site-access-summary.md, docs/memory/workspace/data-site-access-tab-hunt.md
