---
name: model-assistant-reads-the-site
description: The two channel questions of the reading tools (ws_ai_loop_channel_allowed(), ws_ai_loop_channel_told()): where a model assistant reads the site, and why another channel's words stay narrower (#21631)
---

## Which question does a reading tool ask about the channel of its request?
- `ws_ai_loop_channel_allowed()`: may whoever answers be asked here. `read_report`, `read_site`, `read_module`, the site records (comment, campaign, return, subscription) and the post tools ask it through `ws_report_ai_channel_passes()`; a note has no channel and passes.
- A channel closed to Pinegrap AI on purpose, its discussions, a guest's room and another assistant's talk stay closed to a model assistant by that rule alone (`ws_model_channel_verdict()`), so no tool asks Pinegrap AI's gate beside it.

## Which question is asked before another channel's words go into an answer?
- `ws_ai_loop_channel_told($channel, $asked_in)`. The request's own channel: the rule above. Any other: open to Pinegrap AI and to the assistant that answers.
- Why narrower: the answer is read by people who may not read that channel. With the first rule alone a model assistant asked in a public channel read out the memory and the board of a private channel opened to it alone (tried 2026-12-26).
- Asked by search_messages, a task found by a filter, notes and Data rows, mail, flow runs, what waits, `read_module`'s memory, board_parts, decisions and my_day, `read_file` and pictures. For Pinegrap AI the two questions are one rule.
- `$asked_in` is given by memory, board_parts, `read_file`, `view_image`, the request's pictures and a drawn canvas's look. The others know no request: a model assistant does not search its own talk or a private channel opened to it alone; it reads those with `read_talk` and `read_channel`.

## What did it fix? (#21631)
- In its own talk and in a private channel opened to it alone a model assistant answered that reports, records and posts "are not read for a channel closed to the assistant", said a file attached there could not be read, and was not shown a picture attached there. The tools asked `ws_ai_channel_allowed()` beside its own rule.

## What was tried? (2026-12-26, a sandbox, a stand-in chat API)
- 27 tool calls in each of 16 places before and after, through `ws_model_kick()` and at the tool's own gate; Pinegrap AI's 324 answers were the same to the letter. No real provider.

Tests: `tests/workspace_ai_channel_told_test.php`. Related: model-assistant-channel-rule.md, workspace-ai-reading-tools.md
