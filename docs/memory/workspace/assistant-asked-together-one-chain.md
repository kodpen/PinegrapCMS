---
name: assistant-asked-together-one-chain
description: Changes asked for in one sentence on one record and what hangs on it go as one chain in the order asked; where Pinegrap AI is told so, and which single cards a chain takes the place of
---

## When do changes go as one chain?
- Two or more changes asked for together, on one record and what hangs on it, go as one `propose_change` of action `chain`, its steps in the order asked for. A single change stays a card of its own, and so does what has nothing to do with the record.
- Before, "tie this submission, reply to it and open me a task" came as three cards in another order (issue #21850): the answer of every single card said "call propose_task for it now", and nothing after the first call spoke of a chain.

## Where is the model told so?
- In the first lines of `propose_change`, in its `chain` parameter and in one line of the system text (which stands just under its 6,000 bytes).
- In the answer of a change kept on its own (`ws_ai_chain_told()` in `ai_chain.php`): send the rest with this one as a chain; a task about the record is a step of it, with the record's tag in its description or `refs`, as a chain refuses a step that names no common record. The answer of `propose_task` says the same (`ws_ai_chain_task_told()`).
- Not told: a flow's job, a kind or an action that is never a step (`ws_change_chain_kept_out()`), a site whose database has no `chain_id`. There the older line about propose_task stands.

## What happens to the single cards proposed before the chain?
- One that a step does goes as the chain is kept (`ws_ai_chain_beside()`): the same record and action with every field it set, or a new record or task of the same name. A refused chain takes nothing.
- One that no step does stays, and so does a new record that another staying card names. The model is told which still stand; sent again as a step, they go too.

## Does the order of single cards follow the request?
- They stand as they were proposed, tasks before changes; the code cannot know the order asked for. Only a chain keeps it.

## What when the model still leaves a card outside?
- Told once an answer (`ws_ai_apart_told()`, `ai_chain_apart.php`; issue #22143: the task came first and the chain without it, or three cards and no chain): right after a chain is kept, and before the answer is taken. The model sends the whole chain again with the card as a step, or says why it stands apart. The second time all is kept as sent.
- Nothing is taken away by it: the chain and the cards stay kept until a chain that holds them is taken, so a second call that fails, or never comes, loses nothing.
- Only when the cards really make one chain: they are checked as the chain they would be (kinds, two to eight steps, one record, the asker's rights). Never in a flow's job.

## Does a task tied to the record only through `refs` count?
- Yes. A model often names the submission in words and puts its tag in `refs` alone (`["contact:175","form:765"]`); a step's `refs` tie it as a tag in its words does, in this check and in the chain itself (issue #22239: before, nothing was told and loose cards stayed).
- One of several is enough: the chain is about the record its steps change, the others in `refs` hinder nothing. A task whose `refs` name only another record stays apart.
- A new record named otherwise in the second chain still takes its card's place, when that chain makes one more of the kind than the one before; the model is told which card went.

## Which cards are left apart?
- Those the person asked for in sentences of their own, and those of a request that says "separately", "ayrı ayrı", "tek tek". One sentence that asks holds them together; of several, one with as many parts as there are cards. Greetings and questions are not counted. A line of a list is a sentence of its own.

Tests: `tests/workspace_ai_asked_together_test.php`, `tests/workspace_ai_chain_apart_test.php`.

Related: assistant-chain-card.md, assistant-chain-apply.md, assistant-chains-overview.md, assistant-change-fields-one-call.md
