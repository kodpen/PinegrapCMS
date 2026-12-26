---
name: workspace-app-text-names
description: "What an application reads names a record only with the scope that reads it: ws_app_text_as_read() and ws_app_answer_as_read() for a text whose record cannot be looked up any more"
---

## What is the rule?
- What an application reads names a record only with the scope that reads it. Where a text does not tell for sure which record it names, the application reads one neutral text whole, never the stored one with a piece cut out. A person reads what is stored.

## Which functions?
- `ws_app_text_as_read($text, $scopes)` for one text, `ws_app_answer_as_read($value, $scopes)` for a whole answer (`includes/workspace/app_titles.php`). `null` scopes read all. A new place that gives an application a stored text calls one of them.
- `api_send()` calls the second before the ETag, the MCP answer and the kept answer of a repeated request are made. A text that is cut, searched or joined earlier is read by the first before that, as the messages are in `ws_rows_as_read()`.
- A copy kept elsewhere (a message forwarded into a note) holds what the one who forwards reads, at the moment of writing: `ws_forward_body_as_read()`.
- A row that gives such a text in brackets and quotes (`("…")`, the daily digest's sheet) ends at the last `")` of its line, so the rows after it are read.
- A flow's run: `ws_flow_steps_as_read($steps, $graph, $scopes)` and, for a box tried, `ws_flow_tried_as_read()` (`change_scopes.php`). A change box's sentence asks the scope of its record and of every kind its fields point at; the record's number stays. A loop's list gathered from that sentence is empty with it. A new door that gives out a run's boxes calls it.
- The wordings it knows stand in `ws_app_title_beginnings()`, in every shipped language; a changed wording is added there and the old one stays, as old rows hold it.

## What does it cost?
- No query. An answer of 200 rows (114 KB) without such a text: 0.4 ms; the kinds of change are loaded only when one is met (measured 2026-12-26).
- A flow's run goes by its graph: no query either.

## Tests?
- `tests/workspace_app_title_names_test.php`, `tests/workspace_flow_run_record_names_test.php`.

Related: workspace-app-record-names.md, workspace-change-scopes.md
