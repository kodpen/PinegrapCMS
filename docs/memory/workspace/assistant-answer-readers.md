---
name: assistant-answer-readers
description: The rule for what an assistant's answer may draw on where others read it: the place itself and the public channels; how the place is put on the asker, which gates ask it, what is told instead (#21725)
---

## What may an answer draw on?
- Architect (2026-12-26): an answer others read draws on the place it is written in and on what every reader of that place may read, the public channels. Not on another private channel or its discussions, a direct message, the asker's own talk or memory. With a guest among the readers: the place alone.
- In the asker's own talk, canvas, Studio and a note nobody else reads nothing is narrower.
- A discussion reads as the channel it is about; a task has its channel's readers, a task in no channel and a shared note the team's.

## How is it kept?
- `ws_ai_asker($row)` (`answer_readers.php`) is `ws_ai_viewer()` with `answers_in`, the place of the request (`ws_ai_answer_place()`). Every reading made for a request takes its asker from it, never from `ws_ai_viewer()` (`tests/workspace_ai_channel_told_test.php`).
- `ws_can_read_channel()` and `ws_can_see_task()` ask `ws_answer_draws_on()` for such a reader. So tags, searches, files, mail, runs, decisions, the digest and a flow's job follow without a line of their own; a new reader that asks those two does too.
- A reader that decides by something else asks `ws_viewer_answers_others()`: a person's own note or table (`record_ai.php`), my_day's counts, time_entries, the inbox.
- What hides a line for good must not run for such a reader: `ws_inbox_visible_rows()` marks a line out of reach as read, and would clear the asker's unread lines.

## Which tasks does an assistant read?
- `ws_search_ai_task_reached()` decides for read_task, read_record, search_records, task_parts and add_task_note: the asker sees it, the answer may draw on it, and its channel is open to whoever answers (`ws_answer_tells_of()`, each assistant by its own switch). The task a request is written on always.

## Which values of a contact is it told?
- Architect (2026-12-27): on a road others read (channel, task, job, somebody else's talk) a proposal's reply names the fields that change, never the values of a contact field; the card shows them to who may see them. Those fields are e-mail, telephone, postal address, identity and tax numbers and the bank account, kept in one list.
- Architect (2026-12-27): `read_record` and `search_records` give the team those values: who names a record in a channel chose to bring it there. With a guest among the readers they give none, and the answer ends with the own-talk sentence.
- The list is `ws_contact_value_fields()` (`contact_values.php`), by kind; `tests/workspace_contact_values_test.php` refuses a kind with such a field that is not on it. A form's own answers, a module's columns and free text go by their name and by what they look like (`ws_contact_value_called()`, `ws_contact_value_in()`).
- `ws_change_told_to_others($row)` narrows a proposal's reply: `ws_ai_propose_change()`, a chain, `ws_ai_propose_bulk()` with its first records, Claude's answer over the API.
- `ws_contact_values_read()` narrows a reading: the one entrance of a model's tools (`ws_ai_permission_tool_run()`), a job's brief, Claude's record endpoint.

## What does the assistant say?
- `ws_ai_answer_readers_rule()`: something may have been left out, not what nor that it was; when it did not find what was asked for it ends with "I can tell you more in our own talk." No count or title hints at the rest.
- Of one record asked for by its id: `ws_ai_record_refusal()` (assistant-claude-request-reads.md).

## What keeps another rule?
- "Remember" lets a channel request read the asker's talk with `read_talk` (Owner, `assistant-talk-channel-consent.md`).
- A record the asker names (an order, a customer) keeps the asker's right (`kind-tags.md`), but for a contact's values before a guest; a page: `assistant-reads-drawn-page.md`.
- An application's own search has no place and keeps its person's reach. Claude's reads over the API name their request: assistant-claude-request-reads.md.

Related: model-assistant-reads-the-site.md, model-assistant-channel-rule.md, assistant-windows-list.md
