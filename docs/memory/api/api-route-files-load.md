---
name: api-route-files-load
description: Which files a Site API call loads: every route's rows, a handler's file only when its route is called; how a caller gets a handler, how a route is added, what it saved
---

## Which files does a Site API call load?
- The rows of every route (`schema.php` and the modules' own), so that a route can be found, its right asked and the OpenAPI document written.
- The file of a route's handler only when that route is called: `api_route_files()` (`includes/api/route_files.php`) names the file of `includes/api/resources/` by route id. A key ending in a dot stands for every id that begins with it; the longest key counts.
- `includes/api/bootstrap.php` keeps `resources/meta.php` and `resources/discovery.php` alone: what they hold is asked before a route is known.
- A module's routes (Workspace, accounting, translation) are not listed: the module loads its own files, or its row names the handler's (`file`), as the Workspace's own rows do (`ws_api_route_files()`).

## How does a caller get a handler?
- `api_route_load($route)` before the call: the router's two calls, `POST /batch`, the `If-Match` check, an MCP tool, a Workspace report's rows, the assistant's posts.
- The router asks rights, limits and the input before it loads the file, and loads it before the replay of an idempotency key, which may call the row's `idempotency_restore`.
- A handler that is still missing is looked for in every resource file: an id not listed costs memory, never an answer.
- Outside a route, whoever calls a resource's function requires that file before the first use, resource files among themselves too.
- `api_openapi_load_declarations()` still loads every resource file for the document and the API reference.

## Why never function_exists()?
- It says no while the file is only not loaded yet: a check would be skipped in silence. A right or a refusal is called plainly after its `require_once`, so a missing file ends the request instead of letting it through.

## How is a new resource or route added?
- A new file: its gate takes `PG_API_ENTRY` or `PG_API_PANEL`; one line in `api_route_files()`; not in `bootstrap.php`. A module's route whose handler only its own call needs names it in its row: `'file' => 'erp/api_edocument.php'`, under `includes/`. A new route under an id already listed needs nothing.
- `tests/api_route_files_load_test.php` fails when a row names a function its file does not reach, when a line of the list has no route, when a file's routes miss a function in a process of its own (all 442), when `orders.list` loads another area, and when a function of a resource, or of a file only resources load, is used without a load before it.
- Every step of the plan load-by-entry-point runs `php tools/test.php load_by_entry_point_asker_rights`: an assistant's read of a module is made with the rights of the person who asked.
- A test that sets stand-ins beside one file reads it with `pg_test_file_alone()` (`tests/helpers/file_alone.php`), which leaves out the loads.

## What did it save?
- At CI's path, no OPcache, peak MB before and after: a Site API call 162.9 → 147.0 on PHP 7.1, 154.5 → 140.0 on 8.3. A visitor's page, a panel screen and the general job do not load the API: the same as before.
- With the routes built, PHP 7.1, Workspace and accounting on: any call 174.7 before; now 158.7 to 160.1 for most (`orders.list` 160.1), 162.5 for `design.pages.list`.

## What is left?
- The Workspace: its `bootstrap.php` about 41 MB (`workspace/workspace-files-apart.md`: what left it, what could go next) and its `api_*.php` route files that hold rows about 5, loaded for every call while the module is on.
- The rows of all 963 routes, about 11 MB, built for a call of one.

Related: docs/memory/platform/request-memory-limit.md, docs/memory/workspace/workspace-assistant-load.md, docs/memory/api/api-endpoint-rules.md
