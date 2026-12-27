---
name: assistant-times-told
description: How a time reaches Pinegrap AI and the model assistants: the site's day and hour with its distance from UTC (ai_times.php), why, what applications keep, and what a time given back to a tool means
---

## How does a reading tool give a time?
- In the site's zone with its distance from UTC: `2026-12-25T01:22:00+03:00`. `ws_ai_times_tell()` in `includes/workspace/ai_times.php` rewrites every value that is wholly a UTC time as `api_time()` writes it, at any depth; a text that only holds one and a list's `next_cursor` stay.
- Where: `ws_report_ai_route_run()` (every route `read_site`, `read_module`, `read_report` and the side read run), a list's rows before they are measured (`ws_ai_reads_rows_fit()`), the Workspace's own reads, `read_record` and `search_records` of comments, campaigns, returns and subscriptions, the versions of a canvas and a live page.
- Before #21751 a file saved on 25 December at 01:22 was told as 24 December: the model read `2026-12-24T22:22:00Z` and wrote the bare day, which the filter of the written answer cannot see (`assistant-answer-inner.md`).

## Why with the distance, not "01:22" alone?
- The hour that comes twice when the clocks go back would be two moments with one name, and a tool takes the time back: `api_time_parse()` (a filter such as `updated_since`) and `ws_change_local_moment()` (a proposal's date) read the same moment from it as from the UTC form. A bare day is the site's day in both.
- A model that quotes the form as it stands is mended by `ws_answer_inner_said()`.

## What stays in UTC?
- The Site API and its MCP twin, for every application and for Claude: their contract. `GET /workspace/records` runs the assistant's own tool, so `ws_ai_times_tell()` leaves a read alone while `ws_ai_tool_caller()` is set.
- What Claude writes into a channel from such a read still passes `ws_answer_inner_said()`: a UTC hour is said in the site's time, a bare day it worked out itself is not seen.

## How is a new read added?
- A read through `ws_report_ai_route_run()` needs nothing. One that writes its own times uses `ws_ai_time_in_zone()`, before the answer is cut to its room: the form is five characters longer than the UTC one.
- `tests/workspace_ai_times_test.php`: midnight, both changes of the clocks in Europe/Berlin, the way back into a filter and a proposal, an application.

Related: docs/memory/workspace/assistant-money-told.md, docs/memory/workspace/workspace-ai-read-site.md, docs/memory/workspace/workspace-ai-read-module.md
