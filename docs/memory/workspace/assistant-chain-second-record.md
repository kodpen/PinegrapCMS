---
name: assistant-chain-second-record
description: A second chain in one answer of Pinegrap AI takes the first one's place: what the model is told went, the line the person reads for a record without a card, when nothing is said
---

## What happens when a second chain is proposed in one answer?
- It takes the place of the first: one chain an answer. It is not refused, as the way to correct a chain is to send the whole of it again, also when the first was about the wrong record.
- When the first did something that neither the second nor a card beside it does, the answer of the call says so (`ws_ai_chain_went()` in `ai_chain.php`). About another record: its tag and steps, that it has no card now, that the person is to be told which record has one and can ask for the other next, and not to send it again in this answer. About the same record: the steps left out.
- Before (issue #22393), "ship orders 1744 and 1747" got two answers of "the 2 steps are shown under your answer" and one card; most answers said both were prepared.

## When is nothing said?
- When the second chain does all of the first: the same record sent again with one more step, a changed value, another order, or a new record of it called otherwise.
- An `update` counts as done when the later step sets every field it set; another action when the same record gets it again; a new record of a chain about another record only when it is equal in every field.

## What does the person read?
- Under the answer: "The steps for {record} are not proposed yet: an answer holds one set of steps applied in order. Ask for them in your next message." It takes the place of "Not everything this answer names stands under it.", which names no record.
- The record stands there as its tag, so each reader sees its name by their own right; a kind without a tag, and a new record, by the word of its kind alone.
- The line goes when that record's chain is sent again, or single cards beside the chain do its steps. The server cannot know that a first chain was a mistake: a chain corrected to another record leaves the line too.
- A flow's job gets no line, only the model is told: its record is given and its card is the work card.

## Where is it kept?
- In the request's state: `chain_about`, the record of the chain that stands, and `chain_gone`, the steps that went by their record. `ws_ai_new_settle()` hands what is still undone to the answer's words as `gone`.

Tests: `tests/workspace_ai_chain_second_record_test.php`.

Related: assistant-chain-apply.md, assistant-asked-together-one-chain.md, assistant-answer-counts.md
