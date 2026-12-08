---
name: workspace-flows-assist-filter-chip
description: The filter chips under "Which records" of a "Complete with an assistant" box on the flow canvas: which filter draws its own number (days, times) and from where (#14390)
---

## Where is it drawn?
- `chipText()` in `assistRecordsField()` (`assets/js/workspace_flow.js`), shown when the box's Job tab is on "Over a list". The server's words for the same filter are `ws_assist_filter_label()` (`includes/workspace/assist_list.php`); both must give the same number.
- Test: `tests/workspace_flow_assist_chip_test.php` cuts `chipText()` out of the script and runs it in node.

## Which filters draw a number of their own?
- "Not looked at for N days" (`not_looked`): template `fl_assist_filter_days` with the filter's `days`, else the list's default.
- "Asked for at least N times" (`asked`, source Addresses not found): template `fl_assist_filter_times` with the filter's `times`; without `times` the filter list's label, which holds `WS_ASSIST_UP_TIMES_DEFAULT` (5).
- Every other filter draws the filter list's `label`. "Translation missing" shows its languages as toggle chips under it, not in the chip.

## What was the fault? (#14390, issue #14365)
- Symptom: a box made or changed through the API or Pinegrap AI with `times` other than 5 showed "Asked for at least 5 times" on the canvas while the job used its own N.
- Cause: `chipText()` read only `days`; every other filter took the list's label, built with the default count. `ws_assist_filters_normalize()` keeps `times`, so the box held the right number all along.
- A new filter with a number of its own gets a canvas template beside `fl_assist_filter_days` and its branch in `chipText()`, matching `ws_assist_filter_label()`.

Related: docs/memory/workspace/workspace-flows-assist-upkeep.md
