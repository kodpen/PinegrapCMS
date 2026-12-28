---
name: assistant-chain-hint-turns
description: The hint that single cards belong in one chain is given however many calls the reading took: the calls it adds (chain_turns), where it is given, what is kept when no chain comes
---

## Does the hint depend on how many calls the reading took?
- No. A request has eight calls (`WS_AI_MAX_STEPS`); the hint needs two more after it, the chain and the answer. Where they are missing, `ws_ai_apart_told()` (`ai_chain_apart.php`) adds just those to the request as `chain_turns` in its state, and `ws_ai_request_turns()` counts them, as it does `look_turns` and `aside_turns`.
- It is given once an answer, so a request of eight calls ends with the ninth at the latest. The day's tokens and an assistant's monthly limit are asked before or at each call as ever.
- Before (issue #22312), an answer with the 7th or 8th call was taken with its single cards, and nobody told the model.

## Where is it given?
- As an answer comes (`ws_ai_finish_answer()`): the 7th call too, where every other hint has no room left.
- Before the last call (`ws_ai_step()`): that call has no tools (`ws_ai_final()`) and its answer never passes `ws_ai_finish_answer()`, so cards proposed by the 7th call are told of here, and the call keeps its tools.
- As a chain is kept with a card left outside it (`ws_ai_propose_chain()`). An answer written in the same turn is held back also where only the added calls leave room for it.

## Do other hints get more room by it?
- No. The added calls are exactly the two the hint needs, so the call after it stands where `$steps < turns - 2` is false. In the turn that adds them the loop goes by the number it began with, and `ws_ai_change_kinds_gate()` takes `chain_turns` off.

## What if the chain is not made?
- The cards stay as they were: an answer that says why they stand apart, a chain that is refused, or a further single card ends with all of them under the answer.
- The answer that was sent back is kept in `chain_apart.answer`. When the call after it cannot be made (the day's allowance or the month's tokens used up, the AI service not reached three times), that answer goes out with its cards (`ws_ai_apart_answered()`, `ws_ai_quota_close()`) instead of the request failing.

Tests: `tests/workspace_ai_chain_hint_turns_test.php`, `tests/workspace_ai_chain_apart_test.php`.

Related: assistant-asked-together-one-chain.md, workspace-ai-turn-calls.md, assistant-side-read.md
