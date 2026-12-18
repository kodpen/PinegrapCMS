---
name: data-site-access-tab
description: The Share window's Site access tab of a Data table (#15980, drawn anew 2026-12): who sees it, what it holds top to bottom, what a change keeps, the user picker's right, site_save and its checks
module: data_site, data_site_tab
---

## Where is it set?
- On a table's page, ⋯ → Shares opens the Share window (`#ws-wt-shares`, 32rem). For whoever manages the table (`ws_wtable_may(…, 'manage')`), once step 11.0.331 ran, it is titled "Share" with two tabs (`.pg-seg.pg-list-seg`): "Team", the shares as before, and "Site access" (`#ws-wt-site-access`). Anyone else sees "Shared with" alone. The foot (`pg_data_site_foot_html()`) shows only on Site access.
- The tab, top to bottom (`pg_data_site_access_pane()`, `includes/fn/data_site_tab.php`): a refusal's alert, if any; the summary card and the six ready set-ups, outside the form (`data-site-access-summary.md`).
- Then the access grid "Who may do what", a reach scale a permission, its price line, the people picker and the captcha switch (`data-site-access-grid.md`, `data-site-captcha.md`); the list "Table columns"; "Advanced" (Fixed values, "Checks on values", Limits, folded, each with a sub-line); "To use on the site" while a level is open; the unsaved foot and the close question (`data-site-access-cols.md`).
- What a save says, in the window, and its refusals' alert: `data-site-access-tab-save.md`.

## What holds for a change to the tab?
- Owner (2026-12-18): the tab as drawn anew, nothing stored changing (`workflow/decisions-made-workspace-81.md`).
- Its drawing stays in `data_site_tab.php` and its script in `assets/js/pg_data_site_tab.js` (not bundled, `pg_data_site_tab_script()`); `data_site.php` takes no part of the screen.
- A rule both the page and the script need (the sentence, the set-up, what is missing, the column states, the sub-lines) is written once in PHP with its twin in the script and a Node test that holds them equal (`tests/data_site_summary_test.php`, `data_site_cols_test.php`).
- The field names, `site_save` and its checks, the levels' meaning and `pg_data_site_price()`'s sentences are the stored contract; a look change leaves them as they are (`tests/data_site_tab_test.php`).

## Who may name people?
- The picker searches `user_search_action.php`, so only a viewer with the users list's right (manager or above) names new people; any manager of the table keeps or removes those named.
- The save holds the same rule (#16025): `pg_data_site_people_kept()` keeps a person already named on the table (any action) and a new one only from `pg_data_site_people_reachable()`, the enabled accounts in the viewer's users-list scope (`pg_panel_search_scope_sql()`). Before, any table manager could post an account id and read its name back. The API's save goes through it too.

## How is it saved?
- `wt_action=site_save` → `pg_data_site_form_read()` (pure: `site_level[]`, `site_people[action][]`, `site_columns[]`, `site_write[]`, `site_fixed[id]` with `site_fixed_value[id]`, `site_check[id][…]`, `site_limit[…]`, `site_captcha`, counted only with Add at Everyone) → `ws_wtable_site_save()`. Events are not on the tab nor in the API: no screen turns them on.
- `ws_wtable_site_save_check()`: the manager only (404/403), the posted `revision` equal to the table's (`revision_missing`, 409), then the levels, people and rules checks (`data-site-access.md`), fixed values (`data-site-access-tab-hunt.md`); the first problem is said by `pg_data_site_problem_text()`. A number typed wrong is kept as text so the check refuses it.
- It writes the four levels, `site_rules` (NULL while nothing is open, `pg_data_site_rules_text()`), the named people of each action at Named people (ids without an account dropped) and a Site Log line. The revision does not move. `site_save` is in `ws_wtable_actions_without_workspace()`.
- Tests: `tests/data_site_test.php` (the form's reading, the prices, the stored text, the field names).

Related: docs/memory/workspace/data-site-access.md, docs/memory/workspace/data-site-access-summary.md, docs/memory/workspace/data-site-access-cols.md
