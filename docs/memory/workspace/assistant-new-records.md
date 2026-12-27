---
name: assistant-new-records
description: Several new records in one answer (AA1): the name each has (new), a change that names one before it exists (new:a), what a refused, dismissed or later record does to it, replaces
---

## What went wrong before?
- "Give three people a task each" drew no card (2026-12-23). Two causes, both met with a stand-in provider: `propose_change` kept every new record of a kind under one key, so three tasks were written into one change; and one proposal that could not be saved (a meeting without its end) refused the whole answer at every turn until the last one, which posted the words with no proposal at all while the model had been told its cards are shown.

## What is a new record's name?
- `new` on a create: one word of any script, 40 characters, unique in its list (`ws_change_new_name()`). A later change of the same list writes "new:a" in a field of type `ids` (a note's task_id, a group's product_ids). Only what stands before it can be named, so no circle.
- `ws_changes_input()` reads both for Pinegrap AI, Claude's answer and `workspace.changes.propose` alike. Proposed tasks (`propose_task`, Claude's `tasks`) share the same list of names.
- Stored: the field's item keeps `new: ["change:12"]` or `["draft:5"]` beside `to`; no column. The name itself is not kept, and a row of another request is read as not made, unnamed: a name means nothing in another conversation or to another person.
- Not a field with one plain id (a plan item's `contact_id`) nor an update of the new record: its fields go into the create.

## What happens when it is applied?
- `ws_change_apply_check()` lays the made record's id in (`ws_change_new_resolve()`), so the API's dry run meets the same refusal. While the new record waits, the change is refused with its name and keeps waiting. "Apply all" and "For this job" go oldest first, so the record comes before what names it; a task of `propose_task` is opened by hand first.
- Dismissed, failed, stale, stuck or undone: the waiting changes that name it are closed as failed with the reason (`ws_change_new_decided()`), and theirs in turn.
- The kind's own check (`ws_change_check()`) of such a change runs only when it is applied, since it reads the record.
- The card's row reads "New: <name>" until then; the name only for who may see that kind. In the talk all the answer's cards are drawn again after a decision on a named record.

## How does a corrected proposal take the old one's place?
- `replaces` with the card's handle (c12, t5 a proposed task, which the told block now names and read_card reads): `ws_change_new_replace()` sets the waiting card aside as "Replaced"; what named it closes with it, so it is proposed again. Only in the person's own talk, their own card, an earlier request; in a channel this handle does nothing. An application's proposal takes no `replaces`: it never sets a card aside.

## And two equal ones?
- API: each item of the list is a record of its own. Pinegrap AI, which may repeat itself: `assistant-answer-counts.md`. Two of different answers, or a card and a bulk card's row: `assistant-one-job-one-card.md`.

## Tests?
- `tests/workspace_change_new_test.php`, `tests/workspace_ai_new_records_test.php`.

## Who does a proposed task name?
- `ws_ai_assignees_read()` (`ai_new_records.php`): a whole id or a person's tag (`<@user:5>`). Anything else ("5-x") refuses the proposal with "assignees: …", so the model writes it again; before, its digits were read as person 5. A whole id of nobody in the team is left out, and the answer to the model says so.

Related: assistant-answer-counts.md, assistant-job-leave.md, workspace-change-proposals.md, assistant-talk-cards-read.md
