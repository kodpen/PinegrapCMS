---
name: workspace-ai-turn-calls
description: How ws_ai_step() makes one model turn's tool calls: answer, fail and decide last; a failed canvas, page or proposing tool (propose_flow too) holds the turn's answer back; why
---

## In what order are one turn's tool calls made?
- One model turn can hold several calls (the AI bridge reads the model's XML tool calls itself; since 2026-11-26 it drops exact duplicates and caps a turn at 20).
- `ws_ai_turn_order()` (`includes/workspace/ai.php`): the calls that end the request, `answer`, `fail` and `decide`, are made after the turn's other calls; each group keeps the written order, so an answer written before a fail still wins.
- The assistant message saved in the conversation lists the calls in that new order, so every tool result follows its own call: the bridge writes results as `[tool result for <name>]` in order, without ids.

## What holds a turn's answer back?
- `ws_ai_holds_answer($name, $result)`: a `page_*` tool, a canvas tool (`draw_canvas`, `read_canvas`, `edit_canvas`) or a live page tool (`make_live_page`, `read_live_page`, `edit_live_page`) that answered with an error, or whose arguments were not valid JSON. A `page_*` tool's warning holds it back too; a canvas tool's holds it only when the canvas is to be looked at or mended first (`mend`, `shown`, `assistant-looks-at-canvas.md`).
- Every proposing tool too, by its name's beginning: `propose_…` and `draft_…`; by name `ask_page_design` and a flow job's `write_translation` and `mark_checks`; and the tools of the ability `design` (`ws_assistant_abilities()`) that do not begin with `read_` or `find_`. An error or arguments that are no JSON hold; so do `rules` (the rules of a kind in place of a card). A trial's "nothing is kept" is no refusal and holds nothing.
- A refused `propose_…` call marks `propose_refused`: an answer that counts a proposal where none stands is sent back once, then gets "No proposal stands under this answer." (`assistant-answer-counts.md`).
- Before (#22461) both were lists of three names: a refused `propose_flow` held nothing, and the person read "I prepared a flow draft" with no card under it.
- A new tool that leaves a proposal under another beginning is put into `ws_ai_holds_answer()`; `tests/workspace_ai_turn_test.php` walks `ws_assistant_abilities()` and fails for one that is on no list.
- Not held: what writes at once (`add_task_note`, `send_voice_message`, `write_document`, `draw_picture`, `make_video`, the memory, a channel's tools, `fill_screen`, a job's and a keeper's notes).
- A held answer is not posted: its tool result tells the model a tool above failed, and the model fixes it and answers in a later step.
- Only while `$steps < ws_ai_request_turns($row, $state) - 2`: on the last steps the answer goes out as written, so a request still ends. One exception: a chain kept without a card that belongs in it brings the calls it needs along (`assistant-chain-hint-turns.md`).

## Why?
- Built in #11935. dev.pinegrap.com, 2026-11-26: "bir çizim üret kalp şeklinde kırmızı" was answered "İşte kalp şeklindeki kırmızı çizim:" with no canvas under it. One turn held `draw_canvas` twice and `answer` twice; the first `answer` ended the request and the calls after it were dropped, and a failed `draw_canvas` held nothing back (only `page_*` tools did).
- The saved request (ws_ai_requests 3200) kept no state after it was answered at step 0 and the site logged no PHP error, so whether the drawings came after the answer or failed is not known.

## Tests?
- `tests/workspace_ai_turn_test.php`: the order and the hold-back. The loop itself needs a database and a model; not run live.
