---
name: data-site-access-api
description: A Data table's site access in the external API and MCP (#15997): GET and POST /workspace/tables/{id}/site-access, WorkspaceTableSiteAccess, who may, why the save is no MCP tool
module: data_site
---

## Which routes?
- `workspace.tables.site_access`: `GET /workspace/tables/{id}/site-access`, `workspace:read`, an MCP tool (`workspace_tables_site_access`).
- `workspace.tables.site_access_set`: `POST` on the same path, `workspace:write`, dry run, `'mcp' => false`.
- Both routes are new; no route that was there changed. Both ids start `workspace.tables.`, so the Data module alone (`api_data_alone.php`, #15960) carries them with the Workspace off; `tests/data_tables_api_test.php` counts 34 table routes.

## What does the object hold?
- `WorkspaceTableSiteAccess` (`pg_data_site_api_present()`): `table_id`, `revision`, `view`/`add`/`update`/`delete` as `nobody`, `named`, `members`, `everyone` (`pg_data_site_level_keys()`; the level as applied, so a stored everyone on update reads nobody), `people` (action => sorted user ids, only for an action at named), `columns`, `write`, `fixed`, `checks`, `limits`, `captcha`, `events`. An empty map is a JSON object.

## How is it saved?
- The body (`revision` and the four levels required; `people`, `columns`, `write`, `fixed`, `checks`, `limits`, `captcha`) is read by `pg_data_site_api_input()` into the shape of `pg_data_site_form_read()`, then the tab's own `ws_wtable_site_save_check()` and `ws_wtable_site_save()`: no second copy of the rules. It replaces the whole access as the tab's Save does: `captcha` left out is off (#16078); events keep what is stored.
- Refusals: 404 a table not reached, 403 not its manager, 503 before step 11.0.331, 409 `revision_missing` with the revision now, 422 `validation_failed` naming the problem as a field (`pg_data_site_api_problem_field()`: `people.add`, `fixed.4`, `captcha` while add is not everyone or the site has no captcha provider).

## Why is the save no MCP tool?
- Opening a table to the site widens who reads it further than a share, and a share's writes are the person's own (`workflow-table-shares.md`). So the save, like `workspace.table_shares.set`, takes only a team devices session (`ws_api_own_words_only()`), refuses an assistant's application, and is no tool. The read stays a tool, for the table's manager only.
- Tests: `tests/data_site_api_test.php`.

Related: docs/memory/workspace/data-site-access-tab.md, docs/memory/workspace/data-site-access.md, docs/memory/api/api-mcp-no-tool-routes.md, docs/memory/workspace/data-site-overview.md
