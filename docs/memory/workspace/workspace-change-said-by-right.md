---
name: workspace-change-said-by-right
description: Each sentence an applied change says is read with the right of the record it names: the kind its writer gives, who reads it on the card and in the answer, what an application gets
module: assistant_panel
---

## Who reads a sentence that an applied change says?
- Whoever reads the change's values (`ws_change_values_read()`) and holds the right of every record the sentence names; reading the changed record is not enough. "Its order #1042 was cancelled too" on a booking's card asks for bookings and orders.
- The person the change was written for (who applied it in their own name, else the person the job runs for) reads all of it. A sentence without a kind is read by that person alone; where the job ran for the Site keeper, by nobody.
- Architect (2026-12-31, channel message 13929): it carries on the rule that hides a card's values, with the functions that are there; the sentence is stored once, never in a message's text, and each reader of the card is asked for their own right.
- Without the right, one general line (`ws_change_said_line()`): no number, name, document number or link. Who approved for another person gets it also where the write said nothing, so the answer tells nothing.

## What does a writer give?
- Beside `notice` (a sentence a line) or `told` (a list), `kinds`: sentence => kind => record id, 0 for none in particular. `ws_change_said_kinds()` for sentences already made, `ws_change_said_told()` for a list of (kinds, sentences).
- A kind is a tag of `ws_record_kinds()` (its right and scope), else a kind of `ws_change_types()`. A sentence that names two records names two kinds; two sentences with different kinds stand on two lines.
- Unmarked on purpose: a settings change (`ws_change_write_setting()`), whose sentences name campaigns, pages and texts together.
- `test_workspace_change_said_every_writer_names_its_kinds` lists every writer with its kinds; a new place fails there.

## Where is it kept and read?
- `includes/workspace/change_said.php`. In the change's `snapshot`: `said` (applying), `undo_said` (undoing), `said_for` (the person). A bulk change keeps up to ten in its state (`ws_change_said_many()`), each headed by its record's tag; tasks and plan items without one, so leaves given on one card say the bookings they fall on (#23956).
- An applied card shows `said`, an undone one `undo_said` alone: `beside` of `ws_changes_map()`; a job's row through `ws_assist_decided_kept()`; the Assistant's card as `said`. What the card says itself (choices, ways in, tags left out) is marked `shown` and not repeated.
- The answers of Apply and Undo: `ws_change_said_answer()`. A bulk change is only started by the press: until its row is `applied`, an approver is told nothing and the job's row says how far it is (#23956).

## What of a written row of a card of many orders?
- What the step made ("Invoice … was issued.") stands on its row, kept as its third part's kinds: `snapshot.rows[key]` = state, words, kinds. `ws_change_said_row()`: whoever asked reads it whole, another reader by the right of every record it names, an application by its scopes; else the row says "Applied" alone. One kept without its kinds is read by who asked (#23956).

## What does an application get?
- `POST /workspace/changes/{id}/apply`: the sentences whose kinds its scopes read, and the person it acts for too; else the general line. Undo answers `warnings` as well, to the person's own device.

## Where is there no card?
- The record drawer's save: in its answer, by the person's own right (`ws_change_said_own()`). Its change is kept, the sentences are not.
- A scheduled change or a flow's change box in a channel: the run's line, `{{result}}` and the decision hold none; the Site Log has them, and a box without a channel its owner's result. Somebody of the channel with the right reads them nowhere else.

## Which symptom did it fix?
- An approver with every right read only a general line (#23914), and a decision repeated sentences by the right of the changed record alone (#23938).

Tests: `tests/workspace_change_said_by_right_test.php`, `tests/workspace_change_applied_said_test.php`.

Related: docs/memory/workspace/workspace-change-applied-said.md, docs/memory/workspace/workspace-change-readers.md, docs/memory/workspace/workspace-change-scopes.md
