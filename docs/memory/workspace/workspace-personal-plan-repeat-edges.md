---
name: workspace-personal-plan-repeat-edges
description: Repeating plans on My calendar at clock changes and when a series has no time left (#13673)
---

## What does a time do on a clock change?
- Times move by calendar days (`ws_personal_plan_time()`). A start inside the hour the clocks skip moves an hour on; when that puts it at or after its moved end, the time keeps the first time's length (02:30-03:00 becomes 03:30-04:00 that day only).
- The drawer's "Last day of the repeat" (`ws_personal_plan_repeat_present()`) is the last time's start read on the wall clock, so a series ending on the spring-forward day reads back that day and a save keeps its last time.

## What happens to a series with no time left?
- Every earlier time deleted or changed alone, then "This and the following" on the first one left; or the last time left deleted or changed alone: `ws_personal_plan_drop_if_empty()` removes the series row, so no plan without a time stays on the customer card, in the history or in the API list.
- Times changed out of it before stay as plain plans; their `repeat_of` is set to 0.
- The check is pure: `ws_personal_plan_has_time()`.

## What happens to skipped times when a series moves?
- A series moved to another first day, or the part after "This and the following" moved, carries its skipped days to the same times (`ws_personal_plan_skips_carried()`): the k-th time stays the k-th, so a time taken out stays out. A rule of another frequency or step keeps the days (`personal-plan-repeat-hunt.md`).

Related: docs/memory/workspace/workspace-personal-plan-repeat.md
