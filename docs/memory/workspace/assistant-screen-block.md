---
name: assistant-screen-block
description: What an assistant is told of the screen a talk line was asked on (the brief's screen block), one page's figures (page report, GET /reports/pages page_id) and its "Open visitors" button
---

## What does the screen block say?
- `ws_talk_screen_parts()` (`includes/workspace/assistant_talk_screen.php`) puts a `screen` data block in every talk request's brief (`ws_talk_told_parts()`), in place of the old "asked on" block. Built only from the line's place tag (`ws_talk_place_for()`) and its words.
- Panel record screen: `Screen:` and `Record: <#kind:id> (Kind) "label"`, read with the asker's rights; no `Record:` line when they may no longer open it, the kind alone (so for the canvas's file). Each value is one line (`assistant-talk-screen-hunt.md`).
- List or report screen: `Shows:` (the records search_records finds, or the report read_report reads), `Filters:`, and for a list `Sort:` and `Rows shown:` (`assistant-screen-list-order.md`), taken from the line the column appends in brackets after the person's words while the about line is open (`ws_talk_screen_line_parts()`: every part after the name must read "Label: Value").
- Studio: `Screen: Studio`, `Address:` (the page's public address) and `Language:` (`pg_tr_source_language()`); `Page:` only when the request is not a Studio design request, whose own line names the page already. The chosen element's label (its layer name) is in the design brief's selected-element sentence (`pg_design_ai_node_label()`).
- Canvas: `Screen: Artifact Canvas` and its file; a line from the canvas's Assistant tab also carries a `canvas` block (`assistant-talk-canvas.md`). Workspace and Dashboard: the screen's name only.
- With the about line closed the tag names the screen only, and so does the block. Never a screen's HTML, an unsaved value or the address bar's query.
- The Context figure's "This screen" counts the block's text (`pg_assistant_panel_screen_tokens()`).

## How are one page's figures read? (AC2)
- Owner (2026-12-14): asked on a page, the assistant helps about that page, such as how many visitors it got or how the site's visitors stand.
- `GET /reports/pages?page_id=<id>` (`reports.pages`, `visitors:read`): `rows` holds that page's own address alone (records shown on it are their own rows), `days` its page views per day from `visitor_content_hourly` (records shown on it included) and `busiest_day`, the earliest of equal days. 404 for no such page. Without page_id `days` is empty and `busiest_day` null.
- read_report's `page` report reads that route with `page_id` (required) under the asker's visitor right; a person without it gets the refusal sentence. Claude reads the same route; the block's next line names it when the screen shows a page (`ws_talk_screen_page_line()`).
- Sources are the visits that began on the page and Google Search clicks of its row. A channel split per page is left out: the daily summary keeps one dimension a row, and counting raw `visitors` rows by landing page has no index (`visitors/` key rules).

## What does the Studio get?
- A Studio design request is offered read_report with the page report alone (`ws_report_ai_offered()`). A request that read a report is not sent back for proposing no page change (`$state['report_read']`, `ws_ai_finish_answer()`).
- The Studio's drawing (`designer_ai.js`) shows no link buttons yet: left out of AC2, named in its PR.

## What does the link button open?
- `ws_talk_work_line()` keeps the page report's page and days; `ws_talk_report_link()` makes "Open visitors" open `visitors.php?p=custom&from&to&clicks_page=<id>#clicks`, the overview on those days with that page chosen in Clicks and scrolling.

## Tests?
- `tests/assistant_screen_block_test.php` (record, list with filters, closed about line, Studio page, the brief's wiring, the page report and its refusal, the link); `tests/workspace_ai_report_tools_test.php`; `tests/assistant_panel_context_test.php`.

Related: assistant-screen-list-order.md, workspace-ai-read-report.md, assistant-talk-told.md, api/api-visitor-reports.md
