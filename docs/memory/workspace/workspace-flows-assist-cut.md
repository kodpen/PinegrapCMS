---
name: workspace-flows-assist-cut
description: An assistant job cut by its token budget or its turns says so, one that applied its changes says that, and lists of Comments and Addresses not found run and open (#22003-#22005, #22358)
---

## When is a job cut?
- Before each turn `ws_assist_turn_ends()` (called by `ws_ai_step()`) asks `ws_assist_turn_verdict()`: `budget` once the tokens of all the job's requests reach `config.token_budget`, `steps` at the last turn allowed. The turn that crosses the budget is finished, so a job may end a little over it.
- At its budget the job ends with the proposals it has, with no further call of the model. At its last turn the model still writes its answer.
- A record of a list that used its turns ends alone; only the budget stops the whole list. An answer on the card and a review of the second pair of eyes have their own limits.
- A box with no budget runs as before. A number of tokens holds Pinegrap AI too; the Limits tab shows one set over the API as a choice beside the shares.

## Where is it said?
- The record's `stopped` line, the card, the step's sentence in the run view and the box's `summary`, which the next box reads (`ws_assist_stopped_said()`). The outcome stays "Made changes" when something was applied, "Left unfinished" when nothing was.

## What does a job's summary say of its changes?
- `ws_assist_answer_words()`, once the changes were applied: "Applied 2 changes." before the assistant's words; the count alone while others wait; the sentence for a proposal only when nothing was applied and the words claim it was. It is made again when a change is decided or a question answered: `workspace-flows-assist-words.md`.
- Symptom: a job that had applied its change said "Nothing is changed until you press Apply", because `ws_ai_proposed_words()` rewrote the answer before the applying. It is no longer asked for a job.

## How does a list of comments run?
- A comment and a logged address have no tag, so no list of tags names them. `ws_step_assist_untagged()` lets the box be published when the application holds the kind's own scope (`comments:read`, else `workspace:read`).
- Their turn gets the fields from the list's source, not from the reading tools: `ws_assist_item_present()`, only for whoever may change the record (`ws_change_allowed()`).
- Symptom: the box was refused with "its application has no permission for these records" whatever the application held, and past that each record failed as gone.

## May the assistant open the comment it was handed?
- Yes: `read_record` of a kind with no tag (`comment`, `redirect`) answers as the turn's brief does, through `ws_assist_item_present()`: `tag`, `name` (its list's title: the comment's words, the address) and `fields`. The gate before it is unchanged, and whoever may not change the record is told there is no such record.
- A yes/no field is written `true` or `false` in the brief (`ws_assist_fields_text()`), the values `propose_change` takes. The skip hash is taken of the same text: another wording there makes each box look at its records once more.
- Symptom (#22358): "There is no such record" for the very comment in hand, and `published:` with nothing after it, read as an empty date. 4 of 6 turns ended without a proposal, and the next run skipped the comment as not changed.

## Tests
- `tests/workspace_flow_assist_cut_test.php`, `tests/workspace_assist_limits_test.php`.

Related: docs/memory/workspace/workspace-flows-assist-limits.md, docs/memory/workspace/workspace-flows-assist-upkeep.md
