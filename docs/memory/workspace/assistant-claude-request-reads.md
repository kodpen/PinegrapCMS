---
name: assistant-claude-request-reads
description: Claude's general reads and writes over the API name the request they are made for (request=<id>), public channels alone without it; who is not touched, what a record kept back answers (#21837)
---

## Which request does a call of Claude's belong to?
- Every general route of the Workspace, reads and writes, takes the optional query parameter `request` (added by `ws_api_routes_for_request()`, `api.php`), but `/workspace/claude/*` and `/workspace/agent-*`, which name theirs in the path, `/workspace/canvas/*` and the routes that refuse Claude's key; `POST /files/drawings/3d-drafts` takes it for its `message_id`.
- With it the call reaches what the answer of that request may draw on (assistant-answer-readers.md): a write of Claude reaches what the readers of its request may read. Without it the public channels alone, for every routine: a run with older instructions is refused at its claim.
- What is a person's own (a note group, a personal saved reply) is reached only from their own talk. What Claude makes in a channel (canvas, live page, agent question) stands under the request it names, not under another one that runs there.
- The rights are still those of the owner of Claude's application; the request only narrows them. In a private channel the owner does not read, the person who asked in it is the reader (`ws_api_assistant_channel_reader()`).

## Which id is accepted?
- One of Claude's own requests that still has its place: queued, sent or running for a read, claimed (running) for a write. The daily summary, a scheduled message, a task and a flow's job are requests like any other.
- A missing number, a wrong, closed, unclaimed or another assistant's one get one sentence with 404, naming `request` (`ws_api_claude_request_text()`), whether the record is there or not.
- An own talk is reached whole only where its person is the owner whose rights the key uses; another person's request gives the public channels.
- Architect (2026-12-27): channel groups and the planning board stay for the team; with a guest among the readers they are not reached (403), as nothing but the place is.

## Who is not touched?
- A person's own session (OAuth connection, team devices) and every other application: the parameter is taken and changes nothing.
- `ws_api_claude_reader()` narrows a call alike over the API, in a batch and as an MCP tool.

## Where is it kept?
- `ws_api_viewer()` is the one reader every Workspace route takes; it ends in `ws_api_claude_reader()`, which puts `answers_in` on the viewer. A route that reads channels or tasks by `ws_can_read_channel()` / `ws_can_see_task()` follows. A listing with its own SQL asks `ws_viewer_answers_others()` (`ws_channels_for()`, `ws_timeline_channels()`, `ws_api_task_seen_sql()`, `ws_task_time_range()`, `ws_api_notes_list()`).
- A route that finds its channel itself asks `ws_api_claude_channel_stop()` (labels, task fields, reactions). Claude's channel switch is asked for Claude's place, Pinegrap AI's for its own (`ws_answer_tells_of()`): the two never stand in for each other.
- The queue (`GET /workspace/claude/requests`) holds requests of several places: a tag in its texts is named as everybody may read it; the brief names the place's own.
- The reply to an answer leaves out the fields of a change whose record not every reader may open (`ws_ai_change_told()`).

## What is said of a record that is kept back?
- Architect (2026-12-26): "Remember" covers the words of the asker's talk, not the records behind them. Such a record is opened in a channel only where every reader may read it; the refusal says so in one sentence, without a title, and names the way out: ask in your own talk (`ws_ai_record_refusal()`).
- A flow's job never says such a record is gone: not everyone who reads the channel may see it, so it was not read, and the flow can report in the record's own channel or to a person (`ws_ai_job_record_refusal()`).
- Both ask first whether the person may open the record on their own; for everybody else, another application too, it is not there.

Tests: `tests/workspace_claude_request_reads_test.php`. Related: assistant-answer-readers.md, assistant-talk-channel-consent.md
