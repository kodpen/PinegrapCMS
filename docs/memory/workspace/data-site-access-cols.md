---
name: data-site-access-cols
description: The Site access tab's one column list, the Advanced rows' sub-lines, "To use on the site", the unsaved foot and the close question (DSA3): rules, PHP and script twins, tests
module: data_site_tab
---

## How is the column list drawn?
- One list (`pg_data_site_columns_list()`, `includes/fn/data_site_tab.php`), "Table columns" ("Sütunlar"): a column a row, its name and kind, a "Sees" box (`site_columns[]`) and a "Fills in" box (`site_write[]`). Every column is listed; a kind closed to the site is a dim row with `bi-lock` "Closed to the site" and no box. The old footnote is gone.
- A formula has a dash in "Fills in", tooltip "A formula is worked out, not filled in".
- A column with a fixed value wears a pin (`bi-pin-angle-fill`) in place of its box, tooltip "Fixed value: …"; it opens "Fixed values" at the column. The box stays in the page, hidden and clear, so it is not posted: before, a column could be both fixed and written and the save refused it.
- The two heads are buttons: all ticked → clear, else tick all (a fixed column's hidden box left out).

## When is a box column dim or amber?
- `pg_data_site_cols_state()` (twin `colsState()`): "Sees" dim (45 %) while View is closed, "Fills in" while Add and Update are both closed; the boxes still tick.
- A head is amber while its permission is open and nothing is ticked; under the list the warning and its cure in one press ("Tick every column the site may read" / "… may write").
- Notes, in order: all closed → "Columns are chosen once a permission opens; …"; the missing ones; then "View is closed …" / "Add and Update are closed …".

## What do the Advanced rows say?
- Their inside is unchanged; the pills are gone. The sub-line (`pg_data_site_advanced_lines()`, twin `advancedLines()`) says what is set: "1 column: Published", "2 columns: Price, Title", "5 rows a member, 50 rows a day, at most 2,000 in the table", else "Nothing set" / "No limits set". Thousands grouped by the site's separator (`pg_number_separators()`).
- A check counts as set when any of its fields holds something (`pg_data_site_check_set()`). The script turns the lines as their fields change.

## What is "To use on the site"?
- Shown only while a level is open (`pg_data_site_use_card()`): the Data system widget shows the table; a page that adds, updates or deletes rows is written by a developer (`pg_data.js`).

## How does the foot work?
- `pg_data_site_foot_html()`: `span.pg-site-unsaved[role=status]` and Save. The script keeps what the form would post as it came (`data-ws-site-start`); Save is shut until it differs, then "Unsaved changes" with an amber dot stands at its left. Typed back to the start, Save shuts again.
- Closing the drawer (X, Escape, a press outside) while changed asks with `pgConfirm()`: "Close without saving?" / "What you changed in this window is lost." / "Discard the changes" (the Workspace's words, `workspace-windows-unsaved-close.md`). A discard resets the form, redraws each people picker (`pgCombobox.refresh()`) and closes; Cancel keeps it. Before, a person named since the page came stayed shown in the picker after a discard, though not posted.

## Where does the focus start?
- A drawer opened from the address on a whole tab (after a save) puts the focus on the window itself (`openFromHash()` in `workspace_wtables.php`), as its menu item does: no field is marked and Tab starts at the top. DSA2 left it on the first set-up card, the ring on "Closed" whatever card was chosen.

## What pins it?
- `tests/data_site_cols_test.php`: the fields, pin, dash, lock, dim and missing markup, the sub-lines' words, the foot; PHP and script compared in Node over every mix of levels and tick counts.

Related: docs/memory/workspace/data-site-access-summary.md, docs/memory/workspace/data-site-access-tab.md, docs/memory/workspace/data-site-access-drawing.md
