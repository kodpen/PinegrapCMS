---
name: assistant-replaced-card-told
description: What an assistant is told of the older card its proposal replaces: closes by itself as "Replaced", rows counted over the whole answer, a refused call leaves it, a chain replaces nothing
---

## What is the model told of the card that gives way?
- `ws_change_twins_told()`, in the answer of propose_change, propose_bulk_change and propose_task. The older card closes only as the answer is stored, so the words are bound to that: once the answer is sent, c53 closes as a whole, marked "Replaced", or loses n rows and still waits with the others; the person has nothing to do. Before it said only "yours takes that place", and answers called closed cards waiting (issue #21752).
- Rows are counted over the whole answer: `$state['twins']` keeps, by proposal, which parts of which card it takes; a proposal no longer in `$state['proposals']` does not count (`ws_change_twins_held()`).
- A second proposal under the same key (the same record, or the one new record without a name) says that the earlier one of this answer is gone, the person never sees it and the answer does not speak of it (`$state['twins_stood']`). Before, half of the answers warned of a card that was not on the screen (#22318).
- A refused call, a proposal left out as the answer is settled and one taken out again say that the older card still waits as it is (`ws_change_twins_refused_told()`, `ws_change_twins_left_told()`).
- A chain takes no card's place: `ws_change_twins_chain_told()`, added to what `ws_ai_propose_chain()` answers, says that the repeated card still waits. A job is told of no card.
- Claude sends words and changes in one call, so the `changes` parameter says it beforehand (`api_proposals.php`). An application replaces nothing and is told nothing.

Tests: `tests/workspace_change_twins_test.php` (`told_*` cases of `tests/helpers/change_twins_run.php`).

Related: assistant-one-job-one-card.md, assistant-new-records.md
