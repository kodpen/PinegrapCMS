---
name: api-refusals-report
description: Refused calls report: the Refused calls card of Application Access and GET /reports/api-refusals, read from api_request_log by route, error code and application with each code's guide section
module: api_refusals
---

## What does it show?
- The API calls answered 400 or above in the last 30 days (at most 30), from `api_request_log`, added up by route, error code and application, most refused first; each code with the guide section its hint names (`agent-guide-hints.md`), so the owner sees which guide section to mend.
- Nothing new is recorded: what the log retention of API Settings has purged is gone.
- Built in #11236 (plan ai-guide, AG13b; feature G19).

## Where is it?
- `includes/fn/api_refusals.php`: `pg_api_refusals_sql()` (the grouped read), `pg_api_refusals_total_sql()` (the uncapped count), `pg_api_refusals_fold()` (ids out of paths, groups added up), `pg_api_refusals_report($routes, $days)`, `pg_api_refusals_app_label()` (the card's application column).
- Panel: the Refused calls card on Application Access (`api_settings.php`), the busiest twenty, below Applications; a guide section links `agent_guide.php?topic=…` only when the viewer reads that topic there (`pg_api_refusals_guide_topic()` over the topics `agent_guide.php` lists for them); otherwise it is plain text, since a manager sees designers' `design_*` refusals but gets 404 for the designer topic.
- API: `GET /reports/api-refusals` (`reports.api_refusals`, scope `system:read`, params `days` 1–30, `limit` 1–200); handler and `ApiRefusalsReport` in `includes/api/resources/system.php`.
- Tests: `tests/api_refusals_test.php`.

## How are ids folded out of a path?
- The logged path is matched against the routes with the router's narrowing (an int placeholder takes digits only, `also_accepts` methods count): `/orders/12` becomes route `orders.get`, path `/orders/{id}`.
- A path no route takes (wrong address or method) keeps its words and turns each all-digit segment into `{id}`; `route` is null.
- A tool called over MCP is logged as `/mcp` and the route's path (`pg_mcp_route_run()`): it folds to that route, path `/mcp/orders/{id}`, a row apart from the REST one. Before the bug hunt every MCP refusal had `route` null.
- The panel folds against `api_schema()`, which holds the modules' routes too; the API against `api_all_routes()`, which adds the open and discovery routes (no placeholders, so both fold alike).

## Why is the read capped?
- SQL groups by method, raw path, code, application and status (range on `idx_timestamp`), busiest first, at most 2,000 groups (`pg_api_refusals_read_max()`); a client walking thousands of ids would otherwise return a row per id before PHP folds them.
- The cap can leave groups out, so the rows' counts can fall short in an id walk; the API's `total` is counted on its own without the cap (`pg_api_refusals_total()`, bug hunt PR named in `workflow/bug-hunt-areas-api-refusals.md`). Before, it was the sum of the capped rows.

## How are refusals without an error code shown?
- The MCP endpoint logs its own refusals (401 with no token, 400 for a body that is no JSON-RPC, 405, 406 ...) with no code (`pg_mcp_send()`). Such a row is keyed by its status, so a 401 and a 400 of `POST /mcp` are two rows; the card shows the status in the Error code column.
- Before the bug hunt they were one row with the highest status: a flood of 400s read as 401s.
- `status` is the highest status seen in a row with a code; `application_id` is null for a call refused before its key was known, `application_name` null too when the application was removed.

## How is the application named on the card?
- By its name; "Before the key was known" (muted) for app id 0; "A removed application" when the row is gone; "Calls tried on the documentation screen" for the trial credential `__test__<user id>` of `api_docs.php`, which the Applications list hides. The API answers the raw name.
