---
name: assistant-answer-readers
description: The rule for what an assistant's answer may draw on where others read it: the place itself and the public channels; how the place is put on the asker, which gates ask it, what is told instead (#21725)
---

## What may an answer draw on?
- Architect (2026-12-26): an answer others read draws on the place it is written in and on what every reader of that place may read, the public channels. Not on another private channel or its discussions, a direct message, the asker's own talk or memory. With a guest among the readers: the place alone.
- A flow's job is answered in every place its outputs go to, and what it reads is asked for all of them: `workspace-flows-assist-readings.md`.
- In the asker's own talk, canvas, Studio and a note nobody else reads nothing is narrower.
- A discussion reads as the channel it is about; a task has its channel's readers, a task in no channel and a shared note the team's.

## How is it kept?
- `ws_ai_asker($row)` (`answer_readers.php`) is `ws_ai_viewer()` with `answers_in`, the place of the request (`ws_ai_answer_place()`). Every reading made for a request takes its asker from it, never from `ws_ai_viewer()` (`tests/workspace_ai_channel_told_test.php`).
- `ws_can_read_channel()` and `ws_can_see_task()` ask `ws_answer_draws_on()` for such a reader. So tags, searches, files, mail, runs, decisions, the digest and a flow's job follow without a line of their own; a new reader that asks those two does too.
- A file of a person's own talk with an assistant is read in that talk, not for an answer others read (`ws_files_opened()`); "Send to channel" posts a copy, which is the channel's.
- Tried on a sandbox through `ws_ai_permission_tool_run()`, for a channel, a task's request and a forwarded message, with a guest and without: `read_channel`, `search_messages`, `read_task` and `read_file` give the place alone, or the public channels too for the team. (confirmed 1, 2026-12-27)
- A reader that decides by something else asks `ws_viewer_answers_others()`: a person's own note or table (`record_ai.php`), my_day's counts, time_entries, the inbox.
- What hides a line for good must not run for such a reader: `ws_inbox_visible_rows()` marks a line out of reach as read, and would clear the asker's unread lines.

## Which tasks does an assistant read?
- `ws_search_ai_task_reached()` decides for read_task, read_record, search_records, task_parts and add_task_note: the asker sees it, the answer may draw on it, and its channel is open to whoever answers (`ws_answer_tells_of()`, each assistant by its own switch). The task a request is written on always.

## What does the assistant say?
- `ws_ai_answer_readers_rule()`: something may have been left out, not what nor that it was; when it did not find what was asked for it ends with "I can tell you more in our own talk." No count or title hints at the rest.
- In a public channel no guest reads, a second line: a contact's values (`assistant-public-channel-told.md`).
- Where the request may read the asker's own talk ("Remember"), the same line names that talk as given too; without it a model refused a talk it was allowed, "the channel is public" (#22191). The short answer to an added line reads no talk and is not told of one.
- Of one record asked for by its id: `ws_ai_record_refusal()` (assistant-claude-request-reads.md).

## What keeps another rule?
- "Remember" lets a channel request read the asker's talk with `read_talk` (Owner, `assistant-talk-channel-consent.md`).
- A record the asker names (an order, a customer) keeps the asker's right (`kind-tags.md`), but for a contact's values before a guest (`assistant-contact-values.md`); a page: `assistant-reads-drawn-page.md`.
- An application's own search has no place and keeps its person's reach. Claude's reads over the API name their request: assistant-claude-request-reads.md.

Related: model-assistant-reads-the-site.md, model-assistant-channel-rule.md, assistant-windows-list.md
