---
name: assistant-writes-at-once
description: Once a person's own plans or memory were opened in a conversation, no assistant writes with no card where others read: which tools ask, which do not and why, the leave of a job, the card's sentence
---

## What is the rule?
- Architect (2026-12-27): what opened the person's own plans or memory stays in their own talk. From then on until New conversation, a place others read is written by a card alone; the person sees the words before they go.
- One question for every such write: `ws_request_writes_shared_at_once($file)` (`includes/workspace/ai_own_plans.php`, pure), over the marks of `ws_ai_own_marks()` in the request's work file. A new write with no card asks it.

## What asks it?
- `add_task_note`, `draft_post` and the Studio's `draw_picture` (its file lies in the design's public folder), refused with their way out by `ws_ai_own_plans_kept_in()`; Claude's picture route asks the same (403, in a dry run too).
- The memory's three tools, for a channel's and the general memory (`assistant-memory-writes.md`).
- A later answer's changes under "For this job": `ws_talk_leave_at_once()`. They wait as cards, with "Your own plans or memory were opened in this conversation, so what others read is asked." A plan of the person's opened to nobody (`visibility` me) is still applied. What waits as the person presses the leave is applied: they saw it.

## What does not, and why?
- Read by the person alone: a talk's voice message, live page, canvas, video, document and picture (`draw_picture` of a talk lies in the talk's own folder). `edit_canvas` and `edit_live_page` take only a message of that talk.
- Saved by the person: `change_canvas` and `fill_screen` write into what is open on their screen.
- On a card or a button: every `propose_*`, the Studio's page tools, a flow's draft, `ask_page_design`, `draft_feedback`, `console_run`.
- A channel's tools (`post_message` and the like): refused in a talk, and nothing of the person's own is opened elsewhere.
- A permission given for good (`ws_standing_run()`): it writes an on/off value, no words.

## What marks a conversation?
- A plan or a record read (`assistant-own-memory-stays.md`), and an answer that writes a record of the person's own memory, once it is stored. A line that waited for the running answer takes every mark (`ws_talk_added_plans_known()`).

## What of a proposal with a card?
- After a plan the kinds of `ws_ai_own_plans_channel_kinds()` are not proposed at all; after a memory record they are, and the card shows them.

Tests: `tests/assistant_writes_at_once_test.php`; a new tool fails it until it stands on one of its lists.

Related: assistant-own-plans.md, assistant-job-leave.md, assistant-memory-writes.md
