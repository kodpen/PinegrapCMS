---
name: request-memory-ceilings
description: The ceilings of the five measured loads: never raised for new code, where a new file is loaded, how a cut is proved, the Site API's 136 until 2026.11.0 is cut, a train red on a ceiling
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
- Architect (2026-12-25): never for new code. A ceiling goes down after a cut, to the higher figure of PHP 7.1 and the newest PHP plus 2.

## What does every PR keep?
- A new file that one screen, one driver, one job, one route or one module needs is loaded where it is needed: a `require_once` at its callers, a part of `ws_parts()`, a family of `pg_widget_load()`, a route's own files. A line in `functions.php`, in the Workspace's `bootstrap.php` or in a list every call loads is for what nearly every request calls.
- A caller never asks `function_exists()` to learn whether a file is loaded: it requires the file (`platform/sms-campaigns-module-load.md`). Where a path is chosen by whether a function is there, the missing function means refusal, never the weaker path.
- A cut's proof is the figure of `php tools/measure_load.php` before and after, written in the PR, and the ceiling lowered. Taking a module out of `functions.php`: `core/functions-manifest-load.md`.

## Where does each cut stand in memory?
- The general job's part and its looks: `workspace/workspace-part-job.md`. The Workspace's files loaded apart: `workspace/workspace-files-apart.md`. The Site API's route files: `api/api-route-files-load.md`. The picture files: `core/picture-files-load.md`.
- The widget files (owner, 2026-12-26, poll 559): `core/widget-files-load.md`; what stays in every load and why: `core/widget-families-left.md`.

## Why does the Site API's ceiling stand so close to its load?
- Architect (2026-12-27): its bare load stood at 135.19 of 136 MB on PHP 7.1 and grew by about 0.14 a train. A ceiling of the figure plus 2 fills within hours with several trains an hour, and a train stopped by a ceiling stops every PR in it. So until 2026.11.0 is cut, a cut of that load keeps 136: what it gains is the trains' room.
- A train that reads red on a ceiling: the merging session takes out the PR that brought the most and names its coordinator.
- After the cut (architect, 2026-12-28): one small PR measures the five loads anew at CI's path, on PHP 7.1 and the newest PHP, and sets each ceiling to its figure plus 2, none upward. It is the first work of that area a coordinator gives out.

Related: docs/memory/platform/request-memory-limit.md, docs/memory/core/functions-php-split-rules.md, docs/memory/workflow/decisions-made-product-370.md
