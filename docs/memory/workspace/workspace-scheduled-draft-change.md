---
name: workspace-scheduled-draft-change
description: "Make the price 14 dollars on 5 January at 9" asked of Pinegrap AI: propose_scheduled_action hands a record change to propose_flow, never a reminder; kinds, rights, turns, loops, money
---

## What happens when a person asks for a record changed at a set time without the word "flow"?
- The tool's own description (`ws_scheduled_draft_ai_tool()`) sends it to `propose_flow`. Where the model picks `propose_scheduled_action` all the same, its drafting call answers `{"type":"change","record":KIND,"action":"update|delete"}`, no scheduled draft is made, and the conversation is told to call `propose_flow` with the same request (#22324). The person gets one draft: the start "At a time" and the box "Change a record".
- Before, the drafting call knew no action that changes a record: it drafted a task or a notification and wrote in `missing` that a product cannot be changed by a scheduled action, which the answer repeated as a fact (5 of 5 sentences).
- A change that follows another action, or that an event starts, goes the same way.

## How does propose_flow reach the next step?
- "fiyat", "Ocak" or "satıştan" call for no `flow` tool group, so telling the model to call it was not enough: `ws_scheduled_draft_ai_step()` runs `ws_ai_load_tools_run()` for it, which asks every gate again. Where the request may not have the tool, the model is told that a flow does it and is built by hand: so in a flow's assistant job, which has `propose_scheduled_action` but no `propose_flow` ([[workspace-flows-assist-work]]).

## Which kinds, and whose right?
- `ws_scheduled_draft_change_kinds()` takes them from what the box takes: `ws_change_types()` without `ws_scheduled_change_skipped()`, through `ws_change_flow_kinds()` and `ws_flow_change_offers()`. No list of its own.
- The drafting call sees the kinds this person may not change too, and the site says so (`ws_change_allowed()`); the model never decides a right. `propose_flow` and publishing keep their own checks.
- A kind the box does not take: the model is told that this box does not make the change, that another box (a table row, a contact group) may, and else to say so.

## Are there turns enough, and can it go round?
- A request has 8 model calls and the last is words only. The hand-over needs one call with tools after it; without one the answer names the canvas and the box.
- A sentence handed over is kept in `scheduled_flow` of the conversation's state: the same sentence is refused with "Call propose_flow", and it counts among the two scheduled drafts of an answer.

## What about amounts?
- They are `propose_flow`'s own: 14 dollars is 1400, "400 TL" in a shop in dollars is 40000 with `currency` TRY, converted by the site ([[assistant-draft-currency]]).

## And a sentence typed without a conversation?
- No screen does that since the scheduled form went; `ws_scheduled_draft()` has one caller. Its error still names the Flows canvas and the box, for one that comes.

Tests: `tests/workspace_scheduled_draft_change_test.php`. Related: docs/memory/workspace/workspace-scheduled-draft-ai.md, docs/memory/workspace/workspace-flows-change-box.md
