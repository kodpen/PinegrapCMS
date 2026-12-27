---
name: workspace-flows-run-app-names
description: "What a person and an application read of a flow run's boxes (ws_flow_steps_as_read(), ws_flow_box_reads(): a new kind is named there or held) and of a scheduled action's line"
---

## What is the rule?
- What an application reads names a record only with the scope that reads it. A box of a run that read a record, or passed on what such a box gave, says without the scope only what ran; its ids and counts stay, a list is empty, a value is left out. What later boxes are given never changes.
- A person reads by the same rule: a box is told whole to those who may see every record it may name, now; an application needs its scopes as well.
- What the owner typed in the graph stays.

## Which functions?
- `ws_flow_steps_as_read($viewer, $steps, $graph, $scopes, $run, $reader)` for a run's boxes, `ws_flow_tried_as_read()` for a box tried or a trial's step (`change_scopes.php`). `null` scopes are a person's. A list builds `ws_flow_reader()` once for all its runs (`flow_readers.php`). A new door that gives out a run's boxes calls one of them.
- `ws_flow_box_reads($kind, $config)` names the kinds of record a box reads by itself. A new kind of box is added there; one that is not named is held, and `tests/workspace_flow_run_box_records_test.php` fails for it.
- `ws_flow_config_refers()` finds what a box's settings pass on: `{{node.<id>.<field>}}`, `{{var.<name>}}`, `{{trigger.<field>}}`, the words of the run's record, a `<#type:id>` tag. A new word of `ws_scheduled_placeholders()` counts as the run's record's.
- `ws_flow_event_as_read()` does the same for the box of a `workspace.flow.run.*` event, for each subscribed application and its owner (`api_webhook_enqueue()`), and `ws_flow_notice_scoped()` for the inbox line of a run that ended (`ws_notice_run_words()`): held, the line is said anew from the run as it stands, empty when the run is gone; read once for a list (`ws_notice_runs_ahead()`).
- An output is an id or a count when its box declares it with the type `number` (`ws_flow_kinds()`), so a value that tells something else is never declared so.

## Which record is a run about?
- The one of its context (`ws_flow_run_reads()`): the event's, the event's chosen form or contact group, the customer who stopped ordering, the contact it was started for. Without a run the graph's start box tells it. A mention, a failed run's sentence and a context that cannot be read may name any record.
- The assistant's box names its records itself as it is read (`ws_assist_steps_as_read()`); its summary is passed on only where every record its result lists is read.
- A change box and a condition ask the scope of their record and of the kinds their fields point at.

## What of the line “Scheduled action “…” was skipped: …” in a channel?
- What the steps said is told to a person who may see every record the action may name (`ws_flow_person_reads()`: kinds opened whole, records by id, tags as drawn), and to an application with the scopes as well; else the line ends after how it went, its name kept (`ws_scheduled_lines_as_read()`, `scheduled_lines.php`). The stored line never changes; the search follows what is read.
- The line keeps no link to its action: it is found by channel and name. Renamed, changed since or gone: not sure, so without the words; two of that name: both have to be read. Its sentence is known in every shipped language: a changed translation of `ws_scheduled_report()`'s three sentences is added to `ws_scheduled_line_forms()`, or its test fails.

## What does it cost?
- 200 channel lines: 2 to 4 queries, 3 ms; none without such a line. Bell lines of failed runs of 31 boxes: 9 queries, 1 line 4 ms, 50 lines 123 ms (measured 2026-12-26).

## Tests?
- `tests/workspace_flow_run_person_reads_test.php`, `tests/workspace_flow_run_box_records_test.php`, `tests/workspace_flow_run_record_names_test.php`, `tests/workspace_scheduled_line_records_test.php`.

Related: workspace-private-channel-names.md, workspace-app-text-names.md, workspace-change-scopes.md
