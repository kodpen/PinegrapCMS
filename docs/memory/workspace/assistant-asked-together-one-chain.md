---
name: assistant-asked-together-one-chain
description: Changes asked for in one sentence on one record and what hangs on it go as one chain in the order asked; where Pinegrap AI is told so, and which single cards a chain takes the place of
---

## When do changes go as one chain?
- Two or more changes asked for together, on one record and what hangs on it, go as one `propose_change` of action `chain`, its steps in the order asked for. A single change stays a card of its own, and so does what has nothing to do with the record.
- Before, "tie this submission, reply to it and open me a task" came as three cards in another order (issue #21850): the answer of every single card said "call propose_task for it now", and nothing after the first call spoke of a chain.

## Where is the model told so?
- In the first lines of `propose_change`, in its `chain` parameter and in one line of the system text (which stands just under its 6,000 bytes).
- In the answer of a change kept on its own (`ws_ai_chain_told()` in `ai_chain.php`): send the rest with this one as a chain; a task about the record is a step of it, with the record's tag in its description, as a chain refuses a step that names no common record. The answer of `propose_task` says the same (`ws_ai_chain_task_told()`).
- Not told: a flow's job, a kind or an action that is never a step (`ws_change_chain_kept_out()`), a site whose database has no `chain_id`. There the older line about propose_task stands.

## What happens to the single cards proposed before the chain?
- One that a step does goes as the chain is kept (`ws_ai_chain_beside()`): the same record and action with every field it set, or a new record or task of the same name. A refused chain takes nothing.
- One that no step does stays, and so does a new record that another staying card names. The model is told which still stand; sent again as a step, they go too.

## Does the order of single cards follow the request?
- They stand as they were proposed, tasks before changes; the code cannot know the order asked for. Only a chain keeps it.

Tests: `tests/workspace_ai_asked_together_test.php`.

Related: assistant-chain-card.md, assistant-chain-apply.md, assistant-chains-overview.md, assistant-change-fields-one-call.md
