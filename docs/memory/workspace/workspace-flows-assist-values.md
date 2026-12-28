---
name: workspace-flows-assist-values
description: Values in the instruction of "Complete with an assistant" and in the prompts of the two Pinegrap AI boxes go over as data; which records count as read, what the try shows
---

## How do the values reach the assistant?
- What a visitor wrote is never an instruction. `ws_step_assist_apart()` (`flow_assist_box.php`) keeps the instruction as the author wrote it, the value's name in its place ("[Read a form › Answers]"), and what the values hold in the job's `config.values` (8,000 characters at most). It uses `ws_step_post_box_parts()`, as "Write a post" does; there a mark is `[value 1]`.
- `{{node.*}}`, `{{trigger.*}}` and `{{var.*}}` are all data, a variable the flow's author set included.
- `ws_step_assist_values_brief()` writes them as the block `values` (`pg_ai_data_block()`, which a text cannot close) for Pinegrap AI, a model assistant, Claude, an agent and the second pair of eyes.
- The rule holds from the run on: a published box follows it without being saved again. A trial has no run, so its values are empty.
- "Ask Pinegrap AI": the prompt keeps `[value 1]`, what it holds stands at the head of the data block `text`.
- "Ask an agent" writes its prompt as a message in the channel, the values filled in.

## What of an instruction that is values alone?
- No exception, a mention start's message included: the assistant reads it as data and has nothing to do. `ws_step_only_values_warnings()` says so among the flow's warnings for "Complete with an assistant" and "Ask Pinegrap AI", and stops no publishing.

## Which records may a change be proposed for unread?
- `state.seen` at the start (`ws_assist_start()`): the records the author's instruction names, those a person's answer or reply names, a list's record in hand, and the record that started the run by the id its event carries (`config.started`, `ws_assist_started_record()`).
- One that only a value or a memory entry names is read with a tool first; read, it counts.

## When does a value in the brief make the job's texts wait?
- Architect (2026-12-28): on a site with content rules, what a flow's start hands a job counts as the call that would have read it (`ws_content_rules_brief_private()`, asked in `ws_assist_job_start()`).
- Architect (2026-12-28): the mark follows the words. A marked job's result marks the next job of the run whose instruction carries it, straight or through "Ask Pinegrap AI", a loop or a value box. So does the result of Claude's or an application agent's job, whose reads are not seen. An agent's answer and an approval's count by the channel they were given in. Not an outcome, a count or a class.
- A variable: by the mark kept with its text, from this run or one before it (`workspace-flows-variables.md`).
- A message's text (a mention, a guest's message) and a channel's name: by the channel, not of an open one. A task's title, column names and own fields: by the task's channel, or none. A mail's subject and customer: always. Not a number, a state or who wrote it alone, a row or a record.
- Only when the brief carries it: the instruction names the value, or a value box or variable filled from it, and it is not empty. A value box that gives a number carries no words.

## What do people see?
- "Try this box" on the two Pinegrap AI boxes, and the texts of a try over the API for all three (`ws_step_try_texts()` with `ws_step_value_namer()`), give the instruction with the values' names and the values below it. The checks on the card carry the names too. The run view and the job record do not show the instruction.

Tests: `tests/workspace_flow_job_values_test.php`, `tests/content_rules_trigger_brief_test.php`. Related: docs/memory/workspace/content-rules-waits.md, docs/memory/workspace/workspace-flows-assist-jobs.md, docs/memory/workspace/workspace-flows-write-post-box.md
