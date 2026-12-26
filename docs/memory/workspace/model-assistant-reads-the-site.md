---
name: model-assistant-reads-the-site
description: The two channel questions of the reading tools (ws_ai_loop_channel_allowed(), ws_ai_loop_channel_told()): where a model assistant reads the site and what it tells of another channel (#21631)
---

## Which question does a reading tool ask about the channel of its request?
- `ws_ai_loop_channel_allowed()`: may whoever answers be asked here. `read_report`, `read_site`, `read_module`, the site records (comment, campaign, return, subscription) and the post tools ask it through `ws_report_ai_channel_passes()`; a note has no channel and passes.
- A channel closed to Pinegrap AI on purpose, its discussions, a guest's room and another assistant's talk stay closed to a model assistant by that rule alone (`ws_model_channel_verdict()`), so no tool asks Pinegrap AI's gate beside it.

## Which question is asked before another channel's words go into an answer?
- `ws_ai_loop_channel_told($channel, $asker)`: the answer may draw on it (`assistant-answer-readers.md`) and the assistant may tell it: the request's own channel by the rule above, any other only while it is open to Pinegrap AI too. For Pinegrap AI the two are one rule.

## What did it fix? (#21631)
- In its own talk and in a private channel opened to it alone a model assistant answered that reports, records and posts "are not read for a channel closed to the assistant", said a file attached there could not be read, and was not shown a picture attached there. The tools asked `ws_ai_channel_allowed()` beside its own rule.

## What was tried? (2026-12-26, a sandbox, a stand-in chat API)
- 27 tool calls in each of 16 places before and after, through `ws_model_kick()` and at the tool's own gate; Pinegrap AI's 324 answers were the same to the letter. No real provider.

Tests: `tests/workspace_ai_channel_told_test.php`. Related: model-assistant-channel-rule.md, workspace-ai-reading-tools.md
