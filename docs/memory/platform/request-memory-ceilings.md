---
name: request-memory-ceilings
description: The ceilings of the five measured loads: never raised, where a new file is loaded, a cut's proof, what holds until 2026.11.0 is cut (no new line in functions.php), a train red on a ceiling
---

## What are the ceilings, and what were they?
- `pg_loads()` in `tools/load_peaks.php`, held by `tests/request_memory_limit_test.php`, in MB; how a load is measured: `request-memory-limit.md`.

| Load | 2026-12-25 | 2026-12-28 |
|---|---|---|
| A visitor's page | 100 | 76 |
| The same with every widget kind | | 86 |
| A panel screen | 100 | 81 |
| The general job (now: with nothing due) | 142 | 82 |
| A Site API call | 172 | 136 |

- Why they went down: on 2026-12-25 the general job stood at its ceiling, and a train that added a few hundred lines read red on PHP 7.1. The loads were cut by entry point, the largest first, with no behaviour or screen changed.

## May a ceiling be raised?
- Architect (2026-12-25): never for new code. Once 2026.11.0 is cut, a ceiling goes down after a cut, to the higher figure of PHP 7.1 and the newest PHP plus 2; until then it stays (below).

## What does every PR keep?
- A new file that one screen, one driver, one job, one route or one module needs is loaded where it is needed: a `require_once` at its callers, a part of `ws_parts()`, a family of `pg_widget_load()`, a route's own files. A line in `functions.php`, in the Workspace's `bootstrap.php` or in a list every call loads is for what nearly every request calls.
- A caller never asks `function_exists()` to learn whether a file is loaded: it requires the file (`platform/sms-campaigns-module-load.md`). Where a path is chosen by whether a function is there, the missing function means refusal, never the weaker path.
- A cut's proof is the figure of `php tools/measure_load.php` before and after, written in the PR. Taking a module out of `functions.php`: `core/functions-manifest-load.md`.

## Where does each cut stand in memory?
- The general job's part and its looks: `workspace/workspace-part-job.md`. The Workspace's files loaded apart: `workspace/workspace-files-apart.md`. The Site API's route files: `api/api-route-files-load.md`. The picture files: `core/picture-files-load.md`.
- The widget files (owner, 2026-12-26, poll 559): `core/widget-files-load.md`; what stays in every load and why: `core/widget-families-left.md`.

## What holds until 2026.11.0 is cut?
- Architect (2026-12-31): the ceilings of 2026-12-28 (figure plus 2) were full in three days: the source of the files in the general load grew by 531 KB, six files came in, two went out. A train stopped by a ceiling stops every PR in it.
- So a cut keeps the ceiling of all five loads: what it gains is the trains' room (said of the Site API's 136 on 2026-12-27).
- Architect (2026-12-31): no PR adds a `require_once` line to `functions.php` or to the Workspace's `bootstrap.php`: a new file is loaded at its callers. A fix that adds tens of lines to a module of the general load puts its new functions in a file of their own (as `order_restore_said.php`). A file every request really calls: ask the architect first.
- Architect (2026-12-31): `update.php` (0.8 MB, the largest candidate) is not touched: the site updates itself through it. A missed load would leave a site that cannot be updated, and the version that mends it would not reach that site.
- A train that reads red on a ceiling: the merging session takes out the PR that brought the most and names its coordinator.
- After the cut (architect, 2026-12-28): one small PR measures the five loads anew at CI's path, on PHP 7.1 and the newest PHP, and sets each ceiling to its figure plus 2, none upward. It is the first work of that area a coordinator gives out.

Related: docs/memory/platform/request-memory-limit.md, docs/memory/core/functions-php-split-rules.md, docs/memory/workflow/decisions-made-product-370.md
