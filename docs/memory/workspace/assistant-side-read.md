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
- The site, in the tool's answer (`ws_side_read_hint()`), not in the system text: `read_site` or `read_module` asked for 15 rows or more and cut, and every page a request reads by `next_cursor` (#21775: 279,000 tokens for 50 orders). It loads `read_aside` and `read_report` and names them; a sum over a period goes to the report, one over the rows of a list is the site's own (assistant-side-read-sum.md).
- The site never opens the read itself: the reader needs a question complete in itself, which only the model can write, and rows asked for to be shown look the same as rows to be judged.

## How many calls does it take, and who pays?
- Every call of the model is a step of the same request, charged to its person and assistant, held and stopped as its own calls. They come on top of its number of steps: `aside_turns` in `ws_ai_request_turns()`, at most 12 a request (`WS_SIDE_READ_TURNS`), and a new one needs 4 left. The last writes the summary.
- Two tries failed or cut, a call too large or an unreadable one end the side read alone: the request is told so in words and goes on.

## What does the request get?
- A user message, 6,000 characters of what was found at most, in `pg_ai_data_block('side read')`, as data: the notes one by one as far as they fit, then the reader's summary (`assistant-side-read-notes.md`).
- Before it, counted by the site: how many were read, how many noted, how many notes are not listed, and which rows were not looked at. A part is told as the first words of the answer, with the rest offered (`skip` lets a later side read start behind it).
- The same list opened for the same fields by a second side read of one request ends it with the first one's result (`$state['asides_done']`); other fields are read (`assistant-side-read-second-pass.md`).
- The work's list has one line, at its end: "Read 50 orders" (`ws_side_read_label()`), in the talk and in the Studio.

## Does it open by itself?
- No. Only the model knows whether rows are to be judged or shown, and the reader needs a question complete in itself.

## Does it pay?
- Measured on 2026-12-26 with a stand-in model, every character sent divided by 3.3 (#21787). 123 products judged by their description: 7 calls, 67,000 tokens, all 123 seen; before 11 calls, 188,000 tokens, 97 seen. 500 products: 12 calls, 138,000 tokens, all seen. The tools and the system text are about 28,000 characters of each call but those that only note.

## And Claude, jobs, digests?
- Claude over MCP has no such tool: its client reads apart by itself. A flow's assistant job, the digest and an MCP server's alias are not offered it.

Related: docs/memory/workspace/assistant-side-read-lists.md (how a list is gone through), docs/memory/workspace/assistant-tool-answer-size.md, docs/memory/designer/studio-assistant-looks-back.md
