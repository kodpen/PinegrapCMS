---
name: workspace-flows-run-app-names
description: "What an application reads of a flow run's boxes (ws_flow_steps_as_read(), ws_flow_box_reads(): a new kind is named there or held) and of a scheduled action's line (ws_scheduled_lines_as_read())"
---

## What is the rule?
- What an application reads names a record only with the scope that reads it. A box of a run that read a record, or passed on what such a box gave, says without the scope only what ran; its ids and counts stay, a list is empty, a value is left out. A person reads what is stored, and so does the run: what later boxes are given never changes.
- What the owner typed in the flow's graph is the flow's own content and stays.

## Which functions?
- `ws_flow_steps_as_read($steps, $graph, $scopes, $run)` for a run's boxes, `ws_flow_tried_as_read()` for a box tried or a trial's step (`change_scopes.php`; the work is in `flow_scopes.php`). `null` scopes read all. A new door that gives out a run's boxes calls one of them.
- `ws_flow_box_reads($kind, $config)` names the kinds of record a box reads by itself. A new kind of box is added there; one that is not named is held, and `tests/workspace_flow_run_box_records_test.php` fails for it.
- `ws_flow_config_refers()` finds what a box's settings pass on: `{{node.<id>.<field>}}`, `{{var.<name>}}`, `{{trigger.<field>}}`, the words of the run's record, a `<#type:id>` tag. A new word of `ws_scheduled_placeholders()` counts as the run's record's until it is listed there.
- `ws_flow_event_as_read()` does the same for the box of a `workspace.flow.run.*` event, for each subscribed application (`api_webhook_enqueue()`), and `ws_flow_notice_scoped()` for the inbox line of a run that ended (`ws_notice_run_words()`): held, the line is said anew from the run as it stands, and it is empty when the run is gone. A list of lines reads its runs, versions and failed boxes once (`ws_notice_runs_ahead()`).
- An output is an id or a count when its box declares it with the type `number` (`ws_flow_kinds()`), so a value that tells something else is never declared so.

## Which record is a run about?
- The one of its context (`ws_flow_run_reads()`): the event's, the event's chosen form or contact group, the customer who stopped ordering, the contact it was started for. Without a run the graph's start box tells it. A mention, a failed run's sentence and a context that cannot be read may name any record, so no single scope opens them.
- The assistant's box names its records itself as it is read (`ws_assist_steps_as_read()`); its summary is passed on only where every record its result lists is read.
- A change box and a condition ask the scope of their record and of the kinds their fields point at.

## What of the line “Scheduled action “…” was skipped: …” in a channel?
- What the steps said is told with the scopes that read every record the action may name; else the line ends after how it went, its name kept (`ws_scheduled_lines_as_read()`, `scheduled_lines.php`: `ws_rows_as_read()`, `ws_change_scoped_message()`, the API's message lists). The stored line never changes, and the search follows what is read.
- The line keeps no link to its action: it is found by channel and name. Renamed, changed since or gone: not sure, so without the words; two of that name: both have to be read. Its sentence is known in every shipped language: a changed translation of `ws_scheduled_report()`'s three sentences is added to `ws_scheduled_line_forms()`, or its test fails.

## What does it cost?
- The channel lines: two queries for a list, none without such a line. A run's boxes: no query; a run of 61 boxes and 244 steps, each box passing on the one before: 1 ms (measured 2026-12-26).

## Tests?
- `tests/workspace_flow_run_box_records_test.php`, `tests/workspace_flow_run_record_names_test.php`, `tests/workspace_scheduled_line_records_test.php`.

Related: workspace-app-text-names.md, workspace-change-scopes.md
