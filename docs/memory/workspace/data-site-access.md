---
name: data-site-access
description: A Data table's site access (11.0.331): the five ws_wtables columns, ws_wtable_site_people, pg_data_site_may() and the row scope, the rules' check, what goes with an account or a table
module: data_site
---

## What is stored?
- Owner (2026-12-17): `workflow/decisions-made-schema-75.md`. Step 11.0.331 `upgrade_2026_11_0_ws_wtable_site_access()` (#15865).
- `ws_wtables`: `site_view`, `site_add`, `site_update`, `site_delete` (`TINYINT UNSIGNED`, default 0: 0 nobody, 1 named people, 2 every signed-in member, 3 everyone) and `site_rules` (`MEDIUMTEXT NULL`, JSON).
- `ws_wtable_site_people` (`table_id`, `action` 1 view 2 add 3 update 4 delete, `user_id`; that primary key, `idx_user`): at most 200 people an action (`PG_DATA_SITE_PEOPLE_MAX`).
- Every table starts closed: the four levels 0, rules NULL. `pg_data_site_ready()` tells whether the step ran.

## Who may what?
- `pg_data_site_may($table, $action, $user_id, $people)` in `includes/fn/data_site.php`, pure: 1 the user is among the action's people; 2 any `$user_id > 0`; 3 yes. `pg_data_site_level()` reads 3 on update or delete, or a value out of range, as 0.
- Levels and ids are whole numbers only (`pg_data_site_whole()`: an int or a digit string, else -1): `"0.5"`, `"1e0"`, `"8abc"` or `true` are no level and no account. Before the bug hunt (#15921) `is_numeric()` let `"0.5"` pass the levels check as nobody while a TINYINT column stores it as 1, and `"8abc"` matched account 8.
- `pg_data_site_row_scope()`: 'all' for view, add and named people on update and delete; 'own' for a member at level 2 on update and delete; '' when not allowed. `pg_data_site_row_reached()` checks a row: 'own' needs `created_by` equal to the member's id (a signed-out visitor's row is nobody's own).

## Whose is a row?
- Architect (2026-12-17): a row belongs to the person who added it (`created_by`), wherever it was added. The limit "Rows a member may add" (`rows_per_member`) and the "own rows" scope count by that, so rows a team member added in the panel count too. Telling site rows apart would need a column, and none is added for it.
- "Rows added a day" (`adds_per_day`) counts the same way (`pg_data_rows_counts()`). `created_by` survives the bin.
- Before a save: `pg_data_site_levels_check()` (3 refused on update and delete), `pg_data_site_people_check()`.

## What happens to the people given with an action?
- Only an action at Named people (1) keeps people: `pg_data_site_form_read()` and `pg_data_site_api_input()` drop them at 0, 2 and 3, whatever their shape, so they are neither refused nor stored. The API still answers every action under `people`, `[]` where none are named (`pg_data_site_api_present()`).
- A refused people value (422 `people.<action>`): `pg_data_site_problem_text($problems, $people)` says "Name at most 200 people for each action." only for a list longer than that; a string, a number, an object or an id that is no account gets "The people of this action are not a list of accounts." Before the people checks fix every one got the too-many sentence.

## What do the rules hold?
- `pg_data_site_rules_read()` gives every key, nothing open where the text is empty or broken: `columns` (ids the site reads), `write` (ids it writes), `fixed` (id => a constant, `now` on a date, `elapsed` on a number), `checks` (id => `min`, `max`, `max_length`, `pattern`, `one_of`), `limits` (`rows_per_member`, `adds_per_day`, `rows` up to 5000; 0 no limit), `captcha`, `events` (`flows`, `webhooks`, `notifications`; all off).
- `pg_data_site_rules_check($rules, $columns)` lists what is wrong (`'rules'`, `'limits'`, `'write:12'`…). Read: text, number, money, date, status, checkbox, list, formula; written: the same but formula. A person, a row link, a record link, a lookup and a rollup stay closed: they are worked out with a team reader's rights. A fixed column is not also written; checks only on written columns; a pattern is a body without delimiters, matched as UTF-8.

## What goes with an account or a table?
- `pg_user_delete()`, the user import's undo of a never-used account (`includes/import/write_user.php`, since the bug hunt #15921) and the privacy erasure (`ws_wtable_site_people` in `pg_privacy_erase_tables()`) remove the person's rows; the inventory lists the table.
- `ws_wtable_delete_final()` removes a table's rows; a table in the bin keeps them.
- No baseline rebuild: a new site reruns the open version's steps (`platform/install-baseline-build.md`).

Related: docs/memory/workspace/data-site-overview.md, docs/memory/workspace/workflow-tables.md
