---
name: assistant-side-read
description: A side read of Pinegrap AI and model assistants (read_aside): many records or pages read for one question in a conversation of its own, whose summary alone reaches the request
---

## What is a side read?
- A question that needs many records or pages is read in a conversation of its own (`includes/workspace/ai_side_read.php`), with reading tools only and the asker's rights. The request gets its summary, never the records.
- `read_aside` (group `aside`) opens it: `$state['aside']`. While it is open `ws_ai_step()` runs `ws_side_read_step()`, and an answer called in the same turn waits. One at a time.

## Which tools does it have?
- `ws_side_read_tool_names()`, held word for word by `tests/workspace_side_read_test.php`. A tool joins after its whole run is read and found to write, propose, send, ask and start nothing. `read_file` and pictures are left out, and in the Studio its own tools (`ws_ai_studio_own_names()`, `read_report` among them).
- Each call asks the request's tools again (`ws_ai_request_tools()`) and runs through `ws_ai_permission_tool_run()`; a permission's card is told to the request.

## How many calls does it take, and who pays?
- Every call of the model is a step of the same request, charged to its person and assistant, held and stopped as its own calls. They come on top of its number of steps: `aside_turns` in `ws_ai_request_turns()`, at most 12 a request (`WS_SIDE_READ_TURNS`), and a new one needs 4 left. The last writes the summary.
- Two tries failed or cut, a call too large or an unreadable one end the side read alone: the request is told so in words and goes on.

## What does the request get?
- A user message, 6,000 characters of what was found at most, in `pg_ai_data_block('side read')`, as data: the reader's summary, then the notes one by one as far as they fit.
- Before it, counted by the site: how many were read, how many noted, how many notes are not listed, the sum of a money column that was read, and which rows were not looked at. A part is told as the first words of the answer, with the rest offered (`skip` lets a later side read start behind it).
- The same list opened by a second side read of one request ends it with the first one's result (`$state['asides_done']`).
- The work's list has one line, at its end: "Read 50 orders" (`ws_side_read_label()`), in the talk and in the Studio.

## Who sends a request to it?
- `ws_side_read_hint()`: an answer of `read_site` or `read_module` that was cut though many rows were asked for, or that came by a cursor, says in one sentence `read_aside`, or `read_report` for a sum, and loads the tool. The system text has no word of it.
- The site does not open it by itself: only the model knows whether the rows are to be judged or shown, and the reader needs a question complete in itself.

## Does it pay?
- Measured on 2026-12-26 (560 orders, 200 products), characters the request takes in. 50 orders: 72,730 in 6 calls without, about 830 with (2 calls of its own, 2 aside). 200 products: 383,055 in 34 calls, more than a request has, against about 800 (2 and 5). 30 pages as a visitor: 53,933 against about 770 (2 and 3).

## And Claude, jobs, digests?
- Claude over MCP has no such tool: its client reads apart by itself. A flow's assistant job, the digest and an MCP server's alias are not offered it.

Related: docs/memory/workspace/assistant-side-read-lists.md (how a list is gone through), docs/memory/workspace/assistant-tool-answer-size.md, docs/memory/designer/studio-assistant-looks-back.md
