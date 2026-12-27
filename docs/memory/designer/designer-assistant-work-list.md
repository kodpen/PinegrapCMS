---
name: designer-assistant-work-list
description: The work's list of a request in the Studio's Assistant tab (SA2): a line a tool call, Stop, "Go on" and "Start again", the file a request under data/design_ai/
---

## What does the list show?
- A framed list under the person's words (`drawWork()`, `designer_ai.js`): one line a step with a tick, what was done, then the page's name and the result at the right; a refused call has an x and "Not done". While the request runs the last line turns ("Working…", or "Waiting to start"); a closed one ends "Stopped" (pause, amber) or "The request did not finish" (x, red; "Not done" before SA7b read as a second, refused action) with the last place.
- A closed list's head reads "What the assistant did" and the time (the date after today). Board B2, D1's list.
- Lines come from `pg_design_ai_work_tool()` after each of Pinegrap AI's page and site tools (`ws_ai_tool_run()`), and from `pg_design_ai_work_proposed()` when a proposal is kept for the request (`pg_design_ai_proposal_create()`), for Claude too. Claude's list has its proposals and what it made; its reads name no request. A line at work when its request ended: `studio-assistant-3d-drawings.md`.
- Words are chosen when shown (`pg_design_ai_work_present()`, `lang()`); the file keeps kind, tool, where, count, words, ok, time.

## How does Stop work?
- While the person's own request on the page runs, Send is Stop (quiet round button, `bi-stop-fill`). `ai_cancel` now stops a running request too (`pg_design_ai_cancel()`), not only a waiting one; the queued card's Cancel link is gone. An assistant at work finds the request closed: `ws_ai_save()` and `ws_ai_deliver()` already write only an open request.
- After Stop the card is asked for again (`ai_status`) so its list and buttons come back.

## What do "Go on" and "Start again" do?
- Drawn under the newest request only (one filled button at a time) when it was stopped or refused, asked by the viewer, and not taken up yet (`pg_design_ai_work_resumable()`).
- Both send `ai_ask` with `continues` (the old id) and `mode`: `go_on` asks the old words again with its list and transcript, by the request's own assistant, named on the button when the picker shows another ("Go on with Pinegrap AI"); `again` asks afresh, by the picker's assistant (`takeUp()`, SA7b). Neither writes the picker's saved choice. The page is read again either way (a new request's brief). The scope is the old one: a selection by its node id, which must still be on the page.
- `pg_design_ai_work_take_up()` ties them: the new file gets `continues` and `before` (lines, transcript); the old one drops its transcript and gets `continued_by`, so it is taken up once.

## Where is it kept?
- One private file a request: `data/design_ai/request-<id>.json` (`data/` is closed to the web); no table or column. Lines at most 60 (`PG_DESIGN_AI_WORK_LINES`).
- The transcript is Pinegrap AI's conversation (`ai_state`) without the prompt and the page message, cut to 40 entries of 600 characters (`pg_design_ai_work_transcript()`). Kept on Stop (`pg_design_ai_cancel()`) and on a refusal (`ws_ai_finish_fail()`); dropped when the request is answered (`pg_design_ai_request_answer()`), the list stays.
- Written under a lock: calls sent at once lost lines without it. Not swept yet.

## What is a new request told?
- `pg_design_ai_work_brief()` goes before the brief, for Pinegrap AI (`pg_design_ai_start()`) and Claude (`ws_ai_briefing()`): the asker's talk with the assistant (`assistant-page-conversation.md`), and for "Go on" the list and transcript before the stop, each in a data block. Changes made with page tools before a stop were never kept as proposals, so it is told to make those again.
- The system prompt did not change; its hash test stays.

## Where are the tests?
- `tests/designer_ai_work_test.php`: lines, the limit, the transcript, who may take up, the shown states.

Related: docs/memory/designer/designer-assistant-tab.md, docs/memory/designer/studio-assistant-drawing.md, docs/memory/designer/designer-assistant-overview.md
