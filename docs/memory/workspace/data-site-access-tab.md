---
name: data-site-access-tab
description: The Share window's Site access tab of a Data table (DT2): who sees it, what it holds, the user picker's right, the site_save action and its checks
module: data_site
---

## Where is it set?
- On a table's page, ⋯ → Shares opens the Share window (`#ws-wt-shares`). For whoever manages the table (`ws_wtable_may(…, 'manage')`), once step 11.0.331 ran, it is titled "Share" with two tabs (`.pg-seg.pg-list-seg`): "Team", the shares as before, and "Site access" (`#ws-wt-site-access`). Anyone else sees "Shared with" alone. The drawer's foot holds Save only on Site access.
- The tab (`pg_data_site_access_pane()`): the closed line; View, Add, Update, Delete, each a select of `pg_data_site_action_levels()` (Everyone on View and Add only) with one price line (`pg_data_site_price()`); Named people opens a picker under its row.
- Then "Columns the site sees", "Columns the site writes", and Fixed values, "Checks on values" (lowest/highest on a number, length, pattern, one of on text; the shared key "Checks" reads "Ölçümler" in Turkish) and Limits folded.
- A refused save comes back with `site_problem=<key>` and says it in an alert on the tab, as the head behind the window cannot be seen.

## Who may name people?
- The picker searches `user_search_action.php`, so only a viewer with the users list's right (manager or above) names new people; any manager of the table keeps or removes those named. The users' privacy rule stays as it was.

## How is it saved?
- `wt_action=site_save` → `pg_data_site_form_read()` (pure: `site_level[]`, `site_people[action][]`, `site_columns[]`, `site_write[]`, `site_fixed[id]` with `site_fixed_value[id]`, `site_check[id][…]`, `site_limit[…]`) → `ws_wtable_site_save()`. Captcha and events are not on the tab and keep what is stored.
- `ws_wtable_site_save_check()`: the manager only (404/403), the posted `revision` equal to the table's (`revision_missing`, 409), then the levels, people and rules checks (`data-site-access.md`); the first problem is said by `pg_data_site_problem_text()`. A number typed wrong is kept as text so the check refuses it; a check of a column the site does not write is dropped.
- It writes the four levels, `site_rules` (NULL while nothing is open, `pg_data_site_rules_text()`), the named people of each action at Named people (ids without an account dropped) and a Site Log line. The revision does not move. `site_save` is in `ws_wtable_actions_without_workspace()`.
- Tests: `tests/data_site_test.php` (the form's reading, the prices, the stored text, the screen's field names).

Related: docs/memory/workspace/data-site-access.md, docs/memory/plans/data-on-site-access.md, docs/memory/workspace/workflow-table-shares.md
