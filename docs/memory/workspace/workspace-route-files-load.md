---
name: workspace-route-files-load
description: Nine route files of the Workspace that a Site API call loads only when its route is called (api_resources, api_flows …), where shared caller checks belong, what it saved, what is left
---

## Which route files does api.php leave to their routes?
- `api_resources`, `api_flows`, `api_threads`, `api_day`, `api_sync`, `api_inbox`, `api_mcp`, `api_commands`, `api_templates`: they hold only handlers and presenters of the rows written in `api.php` itself.
- `ws_api_routes()` names the file in each of these rows (`ws_api_route_files()`, by the beginning of the route's id; not listed: `api_resources`), and `api_route_load()` loads it before the handler, for the router, `POST /batch`, an MCP tool, a report and the assistant's posts alike.
- A new row of `api.php` whose handler is not in `api_resources.php` needs a line in `ws_api_route_files()`; of two beginnings that fit, the later one in the list wins.

## Who else needs one of them?
- Another route file, a file of the module or the panel that calls a function of the nine requires the file before that line, in its own function; never `function_exists()` (`workspace-files-apart.md`).

## Where does a check that every handler makes belong?
- In `api_caller.php`, loaded for every call: `ws_api_viewer()`, `ws_api_channel_or_404()`, `ws_api_message_or_404()`, `ws_api_person_only()`, `ws_api_own_words_only()`, `ws_api_writer_app_id()`, `ws_api_as_owner()`, `ws_api_log()` and others. A schema a row reads stands there too, beside its presenter: `ws_api_message_forward_schema()` and `ws_api_message_forward_item()`. So does a constant a row reads: the rows of every route are built for each call.
- `ws_api_is_claude()` stays in `api_claude.php` and loads only `api_caller.php`.

## Who describes their objects?
- `ws_openapi_objects()` loads all these files before the OpenAPI document is written: the document leaves out, without an error, an object whose schema function is not loaded.

## Which tests hold it?
- `tests/workspace_files_apart_load_test.php`: the nine are not in the general load, the rows do not ask for them, every row's handler is in the file the row names, every caller loads the file first.
- A test that calls one of these functions requires its file at the top.

## What did it save?
- A Site API call at CI's path, no OPcache, MB of peak, before and after (2026-12-27): 134.96 → 132.44 on PHP 7.1, 127.94 → 125.60 on 8.6 (#22151). Its ceiling stayed at 136: the room is for what lands next. A visitor's page, a panel screen and the general job: the same as before.

## What is left?
- The route files that hold their own rows, once the rows stand apart from the handlers, MB: `api_claude` 0.9, `api_wtables` 0.5, `api_canvas`, `api_channel_reads`, `api_mail` 0.3 each, `api_office_files`, `api_assist_jobs` 0.2 each. `api_claude`, `api_mail` and `api_quiet_hours` hold functions others ask for with `function_exists()`: those guards go first.
- The module's own groups: `workspace-files-apart.md`, "What could go next?".

Related: docs/memory/workspace/workspace-files-apart.md, docs/memory/api/api-route-files-load.md, docs/memory/platform/request-memory-limit.md
