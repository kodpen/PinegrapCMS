---
name: api-agent-requests-read-together
description: The API's lists of agent requests (agent-requests, claude/requests) read messages, files, transcripts, askers, places and tags by list; the functions, the figures, what is left
---

## How does the API read a list of requests?
- `includes/workspace/api_requests_read.php`, loaded by the two lists and by `ws_api_claude_request_present()`, not by `bootstrap.php`.
- `ws_api_requests_present($viewer, $rows, $places, $waited)` draws the rows; `ws_api_requests_read()` reads for all of them first: messages answered, groups of files, transcripts, applications, the people a task is read as, tagged records.
- A request on its own (a claim, an answer) goes the same way with one row: a new field is added in `ws_api_claude_request_present()` alone and takes what it needs from `$read`.
- `ws_request_places()` reads who asked with `ws_ai_viewers()` (rows of `pg_load_user_rows()`) and their channels with one `ws_channels_hold()` for all of them.
- `ws_api_requests_waited_rows()`: one read tells whose own message was deleted; only those go through `ws_agent_waited_row()`, which writes.

## Why, and what did it cost before?
- A connected agent asks these lists again and again. Queries before → after, 45 rows: `agent-requests?status=open` 340 → 140, `running` 338 → 138, `claude/requests?status=open` 333 → 133; 50 rows of every state 275 → 106 and 277 → 100. Answers and stored rows are the same.

## What must a change here keep?
- What was read ahead (`ws_rows_ahead_store()`) is put back as it was after the list: a row held longer would hide a change made later in the request.
- The tags of a closed place are not read at all.
- A list ends no request (`request-place-by-access.md`).
- `tests/workspace_messages_read_together_test.php` runs the list over SQLite: 168 requests cost as many queries as 56, each as it is alone, for a person and for an application.

## What still costs a query a row?
- The task of a request: labels, stage, fields, checks, links, notes, hand-over, about ten a task.
- Requests made of several messages (`ws_agent_waited_messages()`, `agent_wait.php`): an application's name and the tagged records of each.
