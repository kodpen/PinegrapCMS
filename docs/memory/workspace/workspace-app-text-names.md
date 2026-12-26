---
name: workspace-app-text-names
description: "Who reads the record name in a stored text or a change request's title: ws_app_text_as_read(), ws_app_answer_as_read(), ws_titles_open()"
---

## What is the rule?
- What an application reads names a record only with the scope that reads it. Where a text does not tell for sure which record it names, the application reads one neutral text whole, never the stored one with a piece cut out. The title of a flow's request to approve a change names its record to those who may see it, a person and the one an application reads for alike, by their rights at the moment of reading: a right given later shows the name, one taken away leaves the neutral title.

## Which functions?
- `ws_app_text_as_read($text, $scopes, $viewer)` for one text, `ws_app_texts_as_read()` for a list, `ws_app_answer_as_read($value, $scopes, $viewer)` for a whole answer (`includes/workspace/app_titles.php`).
- `null` scopes read all; viewer `null` names no record, `false` leaves the person to a later reading of the same text. A new place that gives a stored text to an application or a person calls one of them; rows of messages go through `ws_rows_as_read()`, rows with another field through `ws_titles_as_read()` (`approvals.php`), before the text is cut short.
- `ws_titles_open()` (`title_readers.php`) answers for a person: a kind they open whole needs no query; for the others the record is the one the request kept in `ws_approvals`, by its exact title. No record kept, a title cut short or one that two records share: neutral, unless the whole kind is open to the reader.
- A row with its message's id and channel (`ws_titles_as_read()`, fields `title` and `body`) is read by its own request: the one of that `message_id`, or in that channel of that `result_message_id` (`ws_title_own_records()`, both indexed). Two requests of one title are told apart there.
- Any other text is looked for by its title, which has no index: that query reads the whole of `ws_approvals`. Give the reading rows with their `id` and `channel_id`.
- The bell and the inbox describe line by line: `ws_inbox_titles_ahead()` (`rows_ahead.php`) reads the titles of all lines first, and `ws_app_texts_as_read()` keeps them for that reader and that one list; the lines then ask nothing.
- `api_send()` calls the second before the ETag, the MCP answer and the kept answer of a repeated request are made. A text that is cut, searched or joined earlier is read by the first before that, as the messages are in `ws_rows_as_read()`.
- A copy kept elsewhere (a message forwarded into a note) holds what the one who forwards reads, at the moment of writing: `ws_forward_body_as_read()`.
- A row that gives such a text in brackets and quotes (`("…")`, the daily digest's sheet) ends at the last `")` of its line, so the rows after it are read.
- The boxes of a flow's run: workspace-flows-run-app-names.md.
- The wordings it knows stand in `ws_app_title_beginnings()`, in every shipped language; a changed wording is added there and the old one stays, as old rows hold it.

## What does it cost?
- A reader who opens the kind whole: no query. Another one: one query for the titles and one a kind, whatever the length of the list. An answer of 200 rows (114 KB) without such a text: 0.4 ms; the kinds of change are loaded only when one is met (measured 2026-12-26). The bell with 100 such lines: 10 queries in all for a member, 0 of them by the lines.

## Tests?
- `tests/workspace_app_title_names_test.php`, `tests/workspace_change_title_person_test.php`.

Related: workspace-flows-run-app-names.md, workspace-app-record-names.md, workspace-change-scopes.md
