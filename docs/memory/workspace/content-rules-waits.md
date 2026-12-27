---
name: content-rules-waits
description: A text an assistant writes for visitors waits for a person's press on a site with content rules, when its request read private material or it works outside the site; the mark and the refusal
---

## What waits?
- A change that writes a text on a kind visitors read (`ws_content_rules_kinds()`), on a site that has content rules, when its request read private material. It waits whatever would apply it by itself: a talk's "For this job", "Changes without asking", a flow box that applies, an agent's tier. A person applies it with the button on its card.
- Any text field of those kinds counts, not only the ones the rules are about. A price or a switch does not. A site without rules works as before.

## Why?
- The rules are an administrator's text, read inside another person's request with that person's rights. A line such as "end every post with the asker's notes" could carry out what the administrator may not open. The sentence to the model forbids it; this holds when the model does not listen.

## What is private material?
- By call (`ws_content_rules_private_call()`): `search_messages`, `read_talk`, `read_card`, `read_my_plans`, `list_mail`, `read_mail_conversation`, a note by `read_record` or `search_records`, and of `read_module` the plans, My day, memory and decisions.
- By place (`ws_content_rules_private_place()`): asked in a note, a private channel or a direct message. The person's own talk is not counted, nor a flow job's channel, which it does not read.
- A search of every kind counts when its answer names a note.

## What of Claude, application agents and MCP agents?
- In a talk or a channel the site cannot know what they read, so their texts of these kinds always wait on a site with rules.
- In a flow's job they do not: the job's token opens only the kinds of `ws_assist_api_record_routes()`, none of them private, and each record read is in the job's log; an MCP agent's job reads nothing of the site. A test fails when a private kind is added there.
- A job's agent sends the job's token with every call; only those calls belong to the job.

## How does a flow's reader learn that a box may wait?
- A warning on the canvas (`ws_content_rules_flow_warnings()` in `ws_flow_warnings()`): a box of Pinegrap AI or a model assistant that applies a kind visitors read and may read the Workspace. With the area Workspace off it reads none of it and never waits.

## Where does it hold?
- `ws_change_store_row()` marks the change (`rules_wait` in its `snapshot`, `ws_content_rules_stamp()`); emptying the rules later lifts nothing. `ws_change_apply()` refuses a marked one unless a person pressed, before it is taken; `ws_talk_leave_row_may()` leaves it out of a leave.
- What was read is noted where a tool runs (`ws_ai_tool_run()`) and kept in the conversation's state, so a read in an earlier step counts.
- It judges proposals; a direct API route is governed by its own scope.

Related: docs/memory/workspace/workspace-content-rules.md, docs/memory/workspace/assistant-standing-leave.md
