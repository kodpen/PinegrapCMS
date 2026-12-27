---
name: api-agent-requests-read-together
description: The API lists of agent requests (agent-requests, claude/requests) read messages, askers, places, tags and the tasks of the requests by list; functions, figures, what is left
---

## How does the API read a list of requests?
- `includes/workspace/api_requests_read.php`, loaded by the two lists and by `ws_api_claude_request_present()`, not by `bootstrap.php`.
- `ws_api_requests_present($viewer, $rows, $places, $waited)` draws the rows; `ws_api_requests_read()` reads for all of them first: messages answered, groups of files, transcripts, applications, the people a task is read as, tagged records.
- A request on its own (a claim, an answer) goes the same way with one row: a new field is added in `ws_api_claude_request_present()` alone and takes what it needs from `$read`.
- `ws_request_places()` reads who asked with `ws_ai_viewers()` (rows of `pg_load_user_rows()`) and their channels with one `ws_channels_hold()` for all of them.
- `ws_api_requests_waited_rows()`: one read tells whose own message was deleted; only those go through `ws_agent_waited_row()`, which writes.

## How is the task of a request read?
- `ws_api_requests_tasks_ahead()` reads for every open request on a task its last ten notes, the three runs before it, the agents of the channel and the people named; an ended request tells nothing of its task and nothing is read for it.
- "The last few of each" is one read with its own `LIMIT` a task, 50 joined to a statement (`ws_rows_ahead_last()`, `rows_ahead.php`): MySQL 5.7 has no window functions.
- Each person who asked sees other records, so the tags are answered for each of them, but the tagged channels, their members, tasks and the people on them are read once for all (`ws_api_requests_tags_ahead()`): `ws_refs_resolve()` takes such rows from what is held (`ws_channels_by_ids()`, `ws_rows_ahead_all()`) and asks each person's own rights.
- `ws_ai_task_words()` is the part of `ws_ai_task_present()` this answer has: title, description, people, notes. The labels, stage, fields, checks and links (`ws_ai_task_whole_present()`) were read for it and thrown away.

## Why, and what did it cost before?
- A connected agent asks these lists again and again. Queries before → after, 45 rows: `agent-requests?status=open` 340 → 140, `running` 338 → 138, `claude/requests?status=open` 333 → 133; 50 rows of every state 275 → 106 and 277 → 100; 90 claims (82 accepted) 3893 → 3799. Answers and stored rows are the same.
- With 45 open requests on 45 tasks: `agent-requests` 514 → 43, `claude/requests` 854 → 47; 90 claims (56 accepted) 5036 → 3400.

## What must a change here keep?
- What was read ahead (`ws_rows_ahead_store()`, `ws_channel_rows_held()`) is put back as it was after the list: a row held longer would hide a change made later in the request.
- The tags of a closed place are not read at all.
- A list ends no request (`request-place-by-access.md`).
- `tests/workspace_messages_read_together_test.php` runs the list over SQLite: 168 requests cost as many queries as 56, each as it is alone, for a person and for an application; 48 requests on tasks cost as many as 16, and those of four askers as those of one.

## What still costs a query a row?
- The name of each application that wrote a note or a message that waited, where it is written as an author (`ws_ai_author()`), once for a list.
- Tagged records of other kinds than channels and tasks (orders, products, files): one query a kind for each person who asked.
- Requests made of several messages: their tags and the asking application come from `$read` (`ws_agent_waited_messages()` takes both, and reads them itself when it is called alone).
