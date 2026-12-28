---
name: assistant-draft-start-condition
description: "Tell me of orders over 5.000 TL" asked of Pinegrap AI: a condition on the record that starts a flow is handed from propose_scheduled_action to a ready setup or propose_flow, never left out
---

## Why was the amount left out of "5.000 TL üstü sipariş gelince bana haber ver"?
- The sentence reads like "whenever something happens", so the model picks `propose_scheduled_action`. Its drafting call knew conditions on days, hours and counts of the site, none on the record that starts it: it drafted a flow for every order and wrote in `missing` that the amount cannot be checked, which the answer repeated as a fact (6 of 6 tries, #22501). "Büyük siparişlerden haberim olsun, 5.000 TL ve üstü" went to `read_flow` with `ready` and came out right.

## What happens now?
- The drafting call may answer a condition `{"type":"record","asks":"..."}`: an amount, a customer, a product, a country. Nothing is drafted then; the conversation is told what does it (`ws_draft_start_told()`, `includes/workspace/draft_start_condition.php`), the road a record change takes ([[workspace-scheduled-draft-change]]).
- Where a sum is compared, the ready setups that start with the same event and ask for an amount stand in that same message, with address, currency and rates (`ws_draft_start_ready()`), so no turn goes into looking.
- Otherwise `propose_flow` is loaded for the next step, with the boxes named: the start, "Read a record", a condition.
- With no turn left the answer names a ready setup or the boxes on the Flows canvas; it never says that it cannot be checked.

## What if the drafting call leaves the sum out all the same?
- The site looks itself: a sum with a currency beside a word that compares ("üstü", "geçerse", "over", "at least") in a sentence whose start is an event, and no count compared with it, is handed over too (`ws_draft_start_sums()`).
- A sum that compares nothing ("50 TL'lik kupon") and one in quotation marks (a title, a message) are left alone. For a text without the marks the message says how to call again: with the text in quotation marks.

## And in propose_flow?
- A new flow that an event starts, with such a sum in the person's line and no box that compares anything, is sent back once (`ws_draft_start_unchecked()`, `flow_start_asked` of the state). The second time it is drafted, so a model that says openly what it left out is heard.

## What does the answer call the card's button?
- By the word on it, in the reader's language: `ws_draft_button_told()` puts `lang('Open as a flow')` into both tools' notes, and says that an amount is written as money alone. Before, some answers wrote "Akışı aç" and one "14 dolar (1400)", the figure the box keeps.

## What becomes of a flow drafted twice in one answer?
- The later draft takes the earlier one's place, and the model is told that the earlier is gone (`ws_flow_draft_again()`): a new flow of the same name, or changes to the same flow that touch every box the earlier ones did. Before, a wrong draft stayed as a second card beside the right one.
- Another name, or changes to other boxes, is a second card, at most two an answer; at two, a draft that replaces one is still taken.

Tests: `tests/workspace_draft_start_condition_test.php`. No real model was asked.

Related: docs/memory/workspace/workspace-scheduled-draft-change.md, docs/memory/workspace/workspace-scheduled-draft-ai.md, docs/memory/workspace/workspace-flows-ready-list.md, docs/memory/workspace/assistant-draft-currency.md
