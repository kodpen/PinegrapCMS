---
name: data-on-site-access
description: Plan data-on-site, steps DT1 to DT3 in detail: what a table's site access stores, who may view, add, update and delete, the row's owner, the Site access tab, the API
---

## What is stored? (DT1)
- As the owner allows it (the poll of agent channel message 3120; its record becomes `workflow/decisions-made-schema-75.md`). Asked: on `ws_wtables` the columns `site_view`, `site_add`, `site_update`, `site_delete` (`TINYINT UNSIGNED NOT NULL DEFAULT 0`: 0 nobody, 1 named people, 2 every signed-in member, 3 everyone) and `site_rules` (`MEDIUMTEXT NULL`, JSON read in PHP).
- Asked too: table `ws_wtable_site_people` (`table_id`, `action` 1 view 2 add 3 update 4 delete, `user_id`; the three are the primary key, `KEY idx_user (user_id)`), 200 people a table.
- 3 is taken only for view and add.
- `site_rules`: `columns` (ids the site reads), `write` (ids the site writes), `fixed` (column id => a constant, `now` or `elapsed`), `checks` (column id => `min`, `max`, `max_length`, `pattern`, `one_of`), `limits` (`rows_per_member`, `adds_per_day`, `rows`), `captcha`, `events`.
- Only plain columns open: text, number, money, date, status, checkbox, list, and a formula to read. A person, a row link, a record link, a lookup and a rollup stay closed: they are worked out with a team reader's rights.

## Who may what? (DT1)
- `pg_data_site_may($table, $action, $user_id, $people)` in `includes/fn/data_site.php`, pure: 0 no; 1 the user is among the action's people; 2 `$user_id > 0`; 3 yes.
- `pg_data_site_row_scope()`: named people update and delete every row; a signed-in member (level 2) only rows whose `created_by` is theirs. `created_by` is the row's owner and survives the bin, so no column is added.
- A user removed from the site loses their `ws_wtable_site_people` rows; the privacy inventory lists a table open to the site.
- Tests red first: each level by action, the scope, `pg_data_site_rules_check()`, level 3 refused for update and delete.

## How is the Site access tab put together? (DT2)
- On a Data table's page "Share" in the head opens the Share window. It gets two tabs: "Team" (today's body, unchanged) and "Site access", for whoever manages the table (`workspace/workflow-table-shares.md`).
- "Site access", top to bottom: one line saying the table is closed to the site until a permission below is opened; four rows "View", "Add", "Update", "Delete", each a select of "Nobody", "Named people", "Every signed-in member", "Everyone" (the last on View and Add only); under a row set to "Named people" a picker of site users; under every row one muted line with the price of the chosen value.
- Then "Columns the site sees" and "Columns the site writes" as check lists of the open kinds; "Fixed values", "Checks" and "Limits" as folded groups; "Save" in the foot.
- The prices. Everyone on View: "Anyone can read these columns, also without the page that shows them." Everyone on Add: "Visitors who are not signed in add rows. A value cannot be proven true; only checks, limits and the row ceiling guard the table." A member on Update or Delete: "Each member changes only the rows they added." Named people: "These people change every row."
- Saved by one action, `ws_wtable_site_save`, for who manages the table, with the table's `revision`.
- Screen check: both tabs, each level, a phone's width, dark.

## What does the API get? (DT3)
- `GET` and `POST /workspace/tables/{id}/site-access` (`workspace:read` / `workspace:write`, dry run), the object `WorkspaceTableSiteAccess`, the MCP tools by the routes' ids. It only adds (`plans/automation-platforms-rules.md`, K1).

Related: docs/memory/plans/data-on-site.md
