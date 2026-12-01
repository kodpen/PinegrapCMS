---
name: bug-hunt-areas-scheduled-actions
description: The bug hunt in scheduled actions (2026-12-01, PR #12707): scheduled.php and scheduled_draft.php, when one runs, its rules, one started by another; the two faults fixed, what read clean
---

## Which area was it?
- `scheduled-actions` (`bug-hunt-areas-13.md`): `includes/workspace/scheduled.php`, `scheduled_draft.php`: when an action runs, the rules that must hold, one action started by another, and the list of them (the Flows list's "Not converted" group). PR #12707.

## What was fixed?
- A name ending in an emoji (🚀) or a capital Ü, or starting with €, lost a byte: `trim($name, '“”')` cuts bytes, not characters. The card of an action it starts showed "Başlatan: Haftalık ÖZ�" (the panel's output replaces the broken byte), and a started run's `{source}` held invalid UTF-8, whose step lines `json_encode()` cannot write. `ws_scheduled_unquote()` takes the quotes off whole (`tests/workspace_scheduled_names_test.php`).
- The end of a run (`ws_scheduled_execute()`) wrote the status and next time worked out from the row it read at its start: a Pause or Cancel pressed meanwhile, a flow switched off (`ws_flow_anchor_set_status()`) or published again with a new time was undone. `ws_scheduled_finish_sql()` writes them only while the row has the status and `updated_at` it read; `next_run_at` comes first in the SET, since MySQL sets columns left to right (`tests/workspace_scheduled_finish_test.php`).

## What was read and found clean?
- `ws_scheduled_next_run()` (well tested: month ends, 29 February, every N weeks, until, clock changes, workdays), `ws_scheduled_hours_hold()`, `ws_scheduled_compare()`.
- A record condition on a money field: kept in minor units, since the form and the flow's condition box send minor units (`saValueInput()`, `conditionValue()`); no unit mix.
- Claims: `ws_scheduled_execute()` by `running_at`, the queue's take by `status = 'waiting'`, a dead take freed after `WS_SCHEDULED_LOCK`; chain depth and the hourly limit in `ws_scheduled_start()`.
- `ws_scheduled_set_status_check()`: a resumed action runs from its next time from now; one whose time went by is refused.
- The draft's tidy-up (`ws_scheduled_draft_when()`, `_condition()`, `_clock()`, `_days()`, `_addresses()`) gives what `ws_scheduled_rule_input()` accepts: same limits of "every", 20 addresses.

## How was the screen checked?
- On a sandbox, the Flows list's "Not converted" group (`workspace_flows.php`) with seeded unconverted actions, light, dark and 390 px: the cards draw whole, no layout fault. `ws_scheduled_finish_sql()` was run against MariaDB: a pause made during the run stays, an untouched row takes the run's status and clears its next time.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workspace/workspace-flows-scheduled-merge.md, docs/memory/workflow/bug-hunt-areas-scheduled-tasks.md
