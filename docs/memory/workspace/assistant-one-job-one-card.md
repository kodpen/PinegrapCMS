---
name: assistant-one-job-one-card
description: One job, one card (AT4): which proposals are the same, the newer in the older one's place, "Done by another card", a bulk card losing a row, a bulk change of one record refused
---

## What went wrong?
- One new product came as a card of its own and as a bulk card of one row (trial site, 2026-12-26). The second stayed open after the first was applied, and a proposal made again in a later answer stood beside the first. PR #21651.

## When are two cards the same job?
- `ws_change_twin_same()` in `includes/workspace/change_twins.php`; every card and every row of a bulk card is read into the same parts.
- A new product, product group or variant set: its code (`name`), any letter case. Two products of one name with another code are two.
- Any other new record: the name, and the same records, people and days (one given against none is another job); a short value both give must be equal; a long text is no sign. A kind without a name: all of it. A new task that names nobody is the asker's own.
- A change: the same record, with no field the newer card lacks. A field that adds (a comment, pictures put after the others) is never corrected by the next. A deletion only another deletion.
- A bulk rule that names no record (every product, a word of the name) is no twin while it waits.

## What happens as a proposal is stored?
- `ws_changes_store()` ends in `ws_change_twins_stored()`. A waiting card of an earlier answer to the same person, in that channel or talk since its last New conversation or on that task, closes as "Replaced"; also in a channel.
- In one answer the card of its own stays and the bulk card loses the row; `ws_ai_new_settle()` leaves out a bulk change whose every row has one.
- A card whose new record other waiting changes name stays beside the newer one, as they would close with it.

## And once one is applied?
- `ws_change_twins_done()`, after a single card, a bulk card (the rows written, `snapshot.made`), a row applied alone and an opened proposed task. What would write the same values closes as "Done by another card", whoever it was proposed to; the changes that named it get the record that was made.
- Another value is not done: that card meets "The record changed after the proposal" when it is applied.
- Of a bulk card only the row leaves; its quiet line counts them (`snapshot.twins`), without names.
- Each line is touched, so open Workspace windows draw it. `assistant_talk_decide` answers `others`, the other answers whose cards closed: the panel and the Studio's tab draw them at once. "Apply all" passes over a card closed meanwhile.

## What is left alone?
- `again` true (one more equal record was asked for): kept as `snapshot.again`, for a proposed task as `again` in the request's work file. Claude's answer takes it too.
- An application's proposals set no card aside, and each new record of theirs is one of its own. A job's card, a chain's step and a card the person made themselves.

## When is a bulk change of one record refused?
- `ws_change_twins_one()`: one record, where its kind takes that action on a card of its own. Pinegrap AI is told the tool with the id; Claude's answer gets 422. A rule that finds one record counts.
- Allowed with one: percent, add and generate (no single change works a value out), a row with a placeholder picture, a card whose other rows were refused, an application's list.

Tests: `tests/workspace_change_twins_test.php`.

Related: assistant-replaced-card-told.md (what the model is told of the card that gives way), assistant-new-records.md, assistant-answer-counts.md, assistant-bulk-work.md, workspace-record-changes.md
