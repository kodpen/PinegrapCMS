---
name: site-api-request-cost
description: Site API (integration.php) cost before a route runs, agent route timings, what PR #17239 cut, calls long by nature, the per-route perf label left to the architect
module: core
---

## What does every call pay before its route?
- `init.php` (about 500 files, 20 MB of PHP), `includes/api/bootstrap.php` (about 150 files) and, through `api_schema()` and the module seam (`includes/api/modules.php`), the whole Workspace module: about 400 files, 23 MB more. One agent poll loads some 1,050 files, 47 MB.
- Without opcache that is about 300 ms of compiling on every call (sandbox: 265-320 ms for `GET /workspace/agent-requests`); with opcache it is a few ms. A site without opcache, or with opcache too small for 47 MB, is slow on every call. Not changed: loading the module's routes without its handlers is an architecture question.
- Then the gates: config, the API settings, `api_apps` present, CORS list, IP lists, the key, the owner, the rate bucket (insert and read), and after the answer the `api_request_log` row and the perf monitor's bucket.

## What did PR #17239 change?
- Schema probes: every web request asked `information_schema` again (`release/schema-cache-file.md`): 26 probes on an agent poll, 37 on a brief, 30 on a channel context; now 0.
- `api_load_owner()` read each permission column (`manage_erp`, `manage_workspace_*`, ...) in its own query, 14 on the sandbox; now one SELECT with the column list from `pg_schema_columns()` (`api_owner_permission_columns_pick()`).
- `api_log_request()` wrote `api_apps.last_used_timestamp` / `last_used_ip` on every call; now at most once a minute (`api_app_last_used_due()`), as a device's row already was. Concurrent calls of one agent waited on that row's lock.
- Queries a call (sandbox, Workspace on): agent-requests 68 to 26, brief 104 to 51, channel context 81 to 35, agent-instructions 68 to 27. Tests: `tests/api_request_cost_test.php`, `tests/schema_has_test.php`.

## How long were the agent routes, before and after?
- Sandbox, opcache on, MariaDB 10.11 on the same machine, one channel, one request; median of 20-40 calls. agent-requests 21 to 12 ms, brief 35 to 20, claim 30 to 19, answer 44 to 32, channel context 30 to 17, agent-instructions 25 to 14.
- A database on another host or MySQL 5.7 pays more a probe (about 6 ms each on the dev site, issue #6070), so the gain there is larger.

## Which calls are long by their nature?
- The Site API holds no request: no route waits for news (agents poll `/workspace/agent-requests`). Long by nature are the calls that move a file or call another server: file uploads and downloads, a link preview fetch, marketplace and label calls (`includes/api/outbound/`), a security scan, `/batch`.
- The perf monitor files them all under one label, `integration.php`; a slow row in `perf_log` keeps its URL, and `api_request_log` keeps every call's path and `duration_ms`, so the route of a slow call can be read there on a site.

## What would a label for each route hold?
- Open, for the architect: `perf_stats` could group the Site API as `integration.php <METHOD> <route path>` (the declared path with `{id}`, not the called one), so the buckets stay bounded by the route count (about 830) and a report can tell a file download from a slow poll. Not built: what a report holds is the owner's (`platform/problem-report.md`).
