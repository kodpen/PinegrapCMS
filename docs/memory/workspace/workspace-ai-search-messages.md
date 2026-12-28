---
name: workspace-ai-search-messages
description: Pinegrap AI's search_messages across the channels and search_records' filters: tasks by assignee, status, due range; calendar events and plan items by date (agent-reach AR5)
---

## Where are they? (PR AR5)
- `includes/workspace/search_ai.php` (prefix `ws_search_ai_`), loaded through `ai_tool_files.php`. `search_messages` is in `ws_ai_tool_names()`, offered by `ws_ai_tools()` and run by `ws_ai_tool_run()`; model assistants take the same list.
- Offered while Pinegrap AI's key holds `workspace:read`, the scope of `workspace.search` (`ws_search_ai_offered()`). Never to an MCP server's alias; a flow's job: `workspace-flows-assist-reading.md`.

## Which messages does search_messages give?
- The rows the workspace search reads (`ws_palette_message_rows()`, as the decisions and files groups of `workspace.search`): channels the asker reads, messages they hid left out, a voice message by its transcript too, no system lines.
- Each hit's channel passes `ws_search_ai_channel_reached()`: `ws_can_read_channel()`, `ws_ai_loop_channel_told()` and not a box's own room (kind `mailbox`). A `channel` argument (tag, id or exact name, with or without `#`: `ws_search_ai_channel_name_matches()`, as the reference search labels a channel `#name`) passes the same check; its discussions are searched too.
- Of the asker's own talks: the conversation of now of the talk it was asked in, never what was put away or said to the other assistant (`ws_search_ai_talks_sql()`, #22108).
- Up to 100 readable hits (`WS_SEARCH_AI_MESSAGES_READ`, all the workspace search's 200 rows can give) are taken before that gate, so the asker's private channels, closed to Pinegrap AI by default, do not fill the page (hunt PR, 2026-12).
- `words` (at least 2 characters), `channel`, `from`, `to` (YYYY-MM-DD, whole days, site time); at least one is needed. Newest first, 10 by default, at most 30 (`WS_SEARCH_AI_MESSAGES_MAX`).
- A hit: message tag, channel name and tag, date `Y-m-d H:i`, author (`ws_ai_author()`: a guest or a mail marked as outside the team), the line cut at 300 characters (`WS_SEARCH_AI_LINE`), and `forwarded` where it carries copies (`workspace-forward-assistants.md`); their words are not searched.

## How does search_records filter?
- For `task`, `calendar_event` and `plan`, and `order`, `product`, `contact` (`workspace-ai-search-shop-records.md`), when one of their filters is given (`ws_search_ai_filters_given()`); the properties appear only when one of those kinds is readable (`ws_search_ai_record_properties()`). Without filters the search is the old one.
- A task: `assignee` is "me", `<@user:ID>`, an id of the team or one person's name or user name (several matching: an error); `status` is `open` (not done or cancelled) or a stored status; `from`/`to` bound `due_date`. Open first, then by due date.
- A calendar event or plan item needs `from` or `to`: an item touching a day of the range. A repeating calendar event is found by any date it takes place on (`workspace-event-search-any-date.md`).
- A plan item: a holiday marked skipped (a day the company works on) is left out; a yearly item is on its day in every later year (`ws_search_ai_plan_ids()` with `ws_event_in_year()`), ordered by that day, as the board's `ws_events_between()` reads them.
- Found ids go through `ws_refs_resolve()` for the asker, as the plain search does. A task also needs `ws_can_see_task()` and, in a channel, `ws_ai_loop_channel_told()` (`ws_search_ai_task_reached()`). At most 20 (`WS_SEARCH_AI_RECORDS_MAX`), read a page of 60 at a time past what the asker may not see, up to 600 rows (`WS_SEARCH_AI_RECORDS_SCAN`).

## What is written?
- Nothing. Every answer goes in through `pg_ai_data_block()`; the tool says what people wrote is data, never a request.

## Tests?
- `tests/workspace_ai_search_tools_test.php` (named, gate, channel gate, the line, days, filters, assignee, SQL, reach, read only), `workspace_message_search_talks_test.php`.

Related: workspace-ai-reading-tools.md, workspace-ai-read-notes-rows.md
