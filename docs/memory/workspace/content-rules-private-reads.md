---
name: content-rules-private-reads
description: Which reads count as private material on a site with content rules, so that a text for visitors waits for a person: the calls, a message's file, a task by its channel, the place asked in
---

## What is private?
- Architect (2026-12-28): what the administrator who wrote the rules could not open by their role. What waits then and who presses: `content-rules-waits.md`.

## Does it matter how a thing reached the request?
- Architect (2026-12-28): no. One function says whether a thing is private material, and every way it reaches a request or a job asks it: a call, a picture shown with the message, a record tagged in it.

## Which calls count, whatever they answer?
- `ws_content_rules_private_call()`: `search_messages`, `read_talk`, `read_card`, `read_my_plans`, `list_mail`, `read_mail_conversation`, a note or a plan item by `read_record` or `search_records`, and of `read_module` the plans, My day, memory and decisions.
- A search of every kind, when its answer names a note or a plan item (`ws_content_rules_private_found()`).

## Which places count?
- `ws_content_rules_private_place()`: asked in a note, a private channel or a direct message. Not the person's own talk, nor a flow job's channel, which it does not read.

## When does a message's file count?
- In a talk or a channel: read by `read_file`, or by `view_image` with `message_id`, whichever channel the message stands in, an open one too. It is judged by its tool, as a message's words are (`ws_content_rules_talk_file()`).
- Not a file of the person's own talk the request was asked in, dropped in this request or an earlier one: the talk does not count by its place, and its files are part of it.
- Not a picture of the site shown by its file name: visitors see it.
- In a flow's job every file counts (`ws_content_rules_job_read_is()`).

## When does a task count?
- In a talk or a channel, when its channel is anything but open; a discussion is judged by the channel it is in (`ws_content_rules_task_private()`).
- One that stands in no channel counts as the person's own, like their plans.
- By whichever call it is read: `read_task`, `read_record`, a search whose answer names it, `read_module` (`task_parts`, `task_bin`, `time_entries`), `list_waiting` (`ws_content_rules_task_ids()`).
- A task of an open channel does not count, nor does one that another record's text only mentions.

## Where is it noted?
- `ws_content_rules_answer_read()`, which every road of a call hands its answer to: a turn's call, one written into an answer's words, a side read's. A refused read is no read.

Related: docs/memory/workspace/content-rules-waits.md, docs/memory/workspace/workspace-content-rules.md
