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

## Who points a request to it?
- The site, in the tool's answer (`ws_side_read_hint()`), not in the system text: `read_site` or `read_module` asked for 15 rows or more and cut, and every page a request reads by `next_cursor` (#21775: 279,000 tokens for 50 orders). It loads `read_aside` and `read_report` and names them; a sum goes to the report.
- The site never opens the read itself: the reader needs a question complete in itself, which only the model can write, and rows asked for to be shown look the same as rows to be judged.

## How many calls does it take, and who pays?
- Every call of the model is a step of the same request, charged to its person and assistant, held and stopped as its own calls. They come on top of its number of steps: `aside_turns` in `ws_ai_request_turns()`, at most 12 a request (`WS_SIDE_READ_TURNS`), and a new one needs 3 left. The last writes the summary.
- Two tries failed or cut, a call too large or an unreadable one end the side read alone: the request is told so in words and goes on.

## How does it read a long list?
- The site follows `next_cursor` of `read_site` and `read_module` itself, up to 60,000 characters an answer or the `limit` given, with empty fields left out. Over 110,000 characters the reader writes notes, and the conversation starts again from them.
- The reads of one turn take 45 seconds at most; the rest is answered "not read yet".

## What does the request get?
- A user message: how many orders, products, pages or records were read, counted by the site, which lists have more, and the summary (6,000 characters) in `pg_ai_data_block('side read')`, as data. Sums and counts come from `read_report`; the tool's words say so.
- The work's list has one line, at its end: "Read 50 orders" (`ws_side_read_label()`), in the talk and in the Studio.

## Does it pay?
- Measured on 2026-12-26 (560 orders, 200 products), characters the request takes in. 50 orders: 72,730 in 6 calls without, about 830 with (2 calls of its own, 2 aside). 200 products: 383,055 in 34 calls, more than a request has, against about 800 (2 and 5). 30 pages as a visitor: 53,933 against about 770 (2 and 3).

## And Claude, jobs, digests?
- Claude over MCP has no such tool: its client reads apart by itself. A flow's assistant job, the digest and an MCP server's alias are not offered it.

Related: docs/memory/workspace/assistant-tool-answer-size.md, docs/memory/designer/studio-assistant-looks-back.md
