---
name: content-rules-private-reads
description: What counts as private material on a site with content rules, so a text for visitors waits: the calls, a file, task or forwarded copy by where it stands, a tagged record, a shown picture
---

## What is private?
- Architect (2026-12-28): what the administrator who wrote the rules could not open by their role. What waits then and who presses: `content-rules-waits.md`.

## Does it matter how a thing reached the request?
- Architect (2026-12-28): no. One function says whether a thing is private material, `ws_content_rules_private_thing()`, and every way it reaches a request or a job asks it.
- What a request carries before a call is asked at each of its steps (`ws_content_rules_told()`): a record tagged in its words counts as the call that would have read it, a message's picture its turns show as `view_image`. Lines written meanwhile and messages that waited with it are in it. A tag the asker may not open is told as hidden and does not count.
- What a flow's start hands a job in its brief counts too: `workspace-flows-assist-values.md`.

## When does a forwarded copy count?
- Architect (2026-12-28): by the place it was forwarded from, in the person's own talk and in an open channel alike. One from an open channel (or a discussion of one) does not count; one whose place is gone does.
- The copies told with the request, those of messages that waited with it and those in a channel read by `read_channel`; a copy left out of the told text does not count (`ws_forward_told_from()`, `state.forwarded_from`).

## Which calls count, whatever they answer?
- `ws_content_rules_private_call()`: `search_messages`, `read_talk`, `read_card`, `read_my_plans`, `list_mail`, `read_mail_conversation`, a note or a plan item by `read_record` or `search_records`, and of `read_module` the plans, My day, memory and decisions.
- A search of every kind, when its answer names a note or a plan item (`ws_content_rules_private_found()`).

## Which places count?
- `ws_content_rules_private_place()`: asked in a note, a private channel or a direct message, or on a task that counts by its channel. Not the person's own talk, nor a flow job's channel, which it does not read.

## When does a file count?
- By where it stands, by whichever call or kind it is read: `read_file`, `view_image` with `message_id`, `read_canvas`, `read_live_page`, `read_module` (`board_file`), `read_record` of a file, `read_site` with a file's number (`ws_content_rules_things_read()`).
- A message's file counts whichever channel the message stands in, an open one too, as a message's words do. Not one of the person's own talk the request was asked in, dropped in this request or an earlier one: its files are part of the talk.
- A file on a task's card counts as the task does; one on a note counts. One that stands in the file manager alone does not (`ws_content_rules_file_private()`).
- Not a picture of the site shown by its file name: visitors see it.
- In a flow's job `read_file` and `view_image` always count (`ws_content_rules_job_read_is()`).

## When does a task count?
- In a talk, a channel or a flow's job, when its channel is anything but open; a discussion is judged by the channel it is in (`ws_content_rules_task_private()`).
- One that stands in no channel counts as the person's own, like their plans.
- By whichever call it is read: `read_task`, `read_record`, a search whose answer names it, `read_module` (`task_parts`, `task_bin`, `time_entries`), `list_waiting` (`ws_content_rules_task_ids()`).
- A task of an open channel does not count, nor does one that another record's text only mentions.

## Where is it noted?
- What was told with the request: `ws_ai_step()`. What a call read: `ws_content_rules_answer_read()`, which every road of a call hands its answer to: a turn's call, one written into an answer's words, a side read's. A refused read is no read.

Related: docs/memory/workspace/content-rules-waits.md, docs/memory/workspace/workspace-content-rules.md
