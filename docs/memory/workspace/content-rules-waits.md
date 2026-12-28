---
name: content-rules-waits
description: A text an assistant writes for visitors waits for a person's press on a site with content rules, when its request read private material or it works outside the site; the mark and the refusal
---

## What waits?
- A change that writes a text on a kind visitors read (`ws_content_rules_kinds()`), on a site that has content rules, when its request read private material. It waits whatever would apply it by itself (a talk's "For this job", "Changes without asking", a flow box, an agent's tier): a person presses its card.
- Any text field of those kinds counts, not only the ones the rules are about. A price or a switch does not. A site without rules works as before.

## Why?
- The rules are an administrator's text, read inside another person's request with that person's rights. A line such as "end every post with the asker's notes" could carry out what the administrator may not open. This holds when the model does not listen.

## What is private material?
- By call (`ws_content_rules_private_call()`): `search_messages`, `read_talk`, `read_card`, `read_my_plans`, `list_mail`, `read_mail_conversation`, a note or a plan item by `read_record` or `search_records`, and of `read_module` the plans, My day, memory and decisions.
- By place (`ws_content_rules_private_place()`): asked in a note, a private channel or a direct message. The person's own talk is not counted, nor a flow job's channel, which it does not read.
- A search of every kind counts when its answer names a note or a plan item (`ws_content_rules_private_found()`).
- Every road of a call ends in `ws_content_rules_answer_read()`: a turn's call, one written into the words of an answer, a side read's.

## What of Claude, application agents and MCP agents?
- In a talk or a channel the site cannot know what they read, so their texts of these kinds always wait on a site with rules.
- In a flow's job Claude's and an application agent's always wait too (`ws_content_rules_job_unseen()`): each holds a key of its own, whose calls without the job's token the job does not see. An MCP agent's waits as words from outside (`job-outside-words-switch.md`).

## How does a job know what it read?
- The mark is the job's, not the process's: `config.read_private` of `ws_assist_jobs`, set by `ws_content_rules_job_read()` after a tool of the job answered (a private call, a file of a message, a search that found a note or a plan item), so it holds over the steps, requests and calls of the job and with no request open. A new way to run a tool calls `ws_content_rules_answer_read()` with the answer.
- A working note kept after such a read marks its job `config.note_private`; the next jobs of the box that are handed the notes are marked by it (`ws_assist_notes_private()`), as long as the entry stands.
- A message of an open channel counts as any other: the call is judged by its tool.
- No mark: the memory entries a box is given and `read_memory`, as in a window: a person chose or wrote them for the assistant to use.

## How does a flow's reader learn that a box may wait?
- A warning on the canvas (`ws_content_rules_flow_warnings()` in `ws_flow_warnings()`): a box of Pinegrap AI or a model assistant that applies a kind visitors read and may read the Workspace (with the area Workspace off it never waits), and any such box of Claude or an application agent, with a sentence of its own.
- The card of a change that a box would have applied says why it waits (`ws_content_rules_card_says()`).

## Where does it hold?
- `ws_change_store_row()` marks the change (`rules_wait` in its `snapshot`, 1 private read, 2 reads not seen, 3 words from outside, `ws_content_rules_stamp()`); emptying the rules later lifts nothing. `ws_change_apply()` refuses a marked one unless a person pressed, before it is taken; `ws_talk_leave_row_may()` leaves it out of a leave.
- What was read is noted where a tool runs (`ws_ai_tool_run()`) and kept in the conversation's state, so a read in an earlier step counts.
- It judges proposals; a direct API route is governed by its own scope.

Related: docs/memory/workspace/workspace-content-rules.md, docs/memory/workspace/assistant-standing-leave.md
