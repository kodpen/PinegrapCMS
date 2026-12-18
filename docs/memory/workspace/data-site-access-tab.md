---
name: data-site-access-tab
description: The Share window's Site access tab of a Data table (#15980): who sees it, what it holds, the user picker's right, the site_save action and its checks
module: data_site, data_site_tab
---

## Where is it set?
- On a table's page, ⋯ → Shares opens the Share window (`#ws-wt-shares`). For whoever manages the table (`ws_wtable_may(…, 'manage')`), once step 11.0.331 ran, it is titled "Share" with two tabs (`.pg-seg.pg-list-seg`): "Team", the shares as before, and "Site access" (`#ws-wt-site-access`). Anyone else sees "Shared with" alone. The drawer's foot holds Save only on Site access.
- The tab (`pg_data_site_access_pane()`, `includes/fn/data_site_tab.php`): the state line, "The table is closed to the site until a permission below is opened." while every level is Nobody, else "The table is open to the site as set below." (`pg_data_site_is_open()`).
- Then View, Add, Update, Delete in the access grid, each a reach scale of `pg_data_site_action_levels()` (Everyone on View and Add only) with one price line (`pg_data_site_price()`) while open; Named people opens a picker under its row (`data-site-access-grid.md`).
- The tab's script (`assets/js/pg_data_site_tab.js`) turns the state line as a level is chosen; until #16025 it said closed on an open table.
- Under Add, while it is Everyone, the switch "Ask visitors who are not signed in for the captcha" (`pg_data_site_captcha_field()`, `site_captcha`, #16078), its line naming the provider ("Asked with Cloudflare Turnstile, …") or, with none, "No captcha provider is set up: set one up in Site Settings to ask for it.", the switch off and disabled. The script shows it as Add turns to Everyone. Rule: `data-site-captcha.md`.
- Then "Columns the site sees", "Columns the site writes", and Fixed values, "Checks on values" (lowest/highest on a number, length, pattern, one of on text; the shared key "Checks" reads "Ölçümler" in Turkish) and Limits folded.
- What a save says, in the window, and its refusals' alert on the tab: `data-site-access-tab-save.md`.

## Who may name people?
- The picker searches `user_search_action.php`, so only a viewer with the users list's right (manager or above) names new people; any manager of the table keeps or removes those named. The users' privacy rule stays as it was.
- The save holds the same rule (#16025): `pg_data_site_people_kept()` keeps a person already named on the table (any action) and a new one only from `pg_data_site_people_reachable()`, the enabled accounts in the viewer's users-list scope (`pg_panel_search_scope_sql()`). Before, any table manager (a role-3 Workspace member too) could post an account id and read its name back in the picker. The API's save goes through it too.

## How is it saved?
- `wt_action=site_save` → `pg_data_site_form_read()` (pure: `site_level[]`, `site_people[action][]`, `site_columns[]`, `site_write[]`, `site_fixed[id]` with `site_fixed_value[id]`, `site_check[id][…]`, `site_limit[…]`, `site_captcha`, counted only with Add at Everyone) → `ws_wtable_site_save()`. Events are not on the tab (nor in the API) and keep what is stored: no screen turns them on.
- `ws_wtable_site_save_check()`: the manager only (404/403), the posted `revision` equal to the table's (`revision_missing`, 409), then the levels, people and rules checks (`data-site-access.md`); the first problem is said by `pg_data_site_problem_text()`. A number typed wrong is kept as text so the check refuses it; a check of a column the site does not write is dropped.
- It writes the four levels, `site_rules` (NULL while nothing is open, `pg_data_site_rules_text()`), the named people of each action at Named people (ids without an account dropped) and a Site Log line. The revision does not move. `site_save` is in `ws_wtable_actions_without_workspace()`.
- Tests: `tests/data_site_test.php` (the form's reading, the prices, the stored text, the screen's field names).

Related: docs/memory/workspace/data-site-access.md, docs/memory/workspace/data-site-overview.md, docs/memory/workspace/workflow-table-shares.md
