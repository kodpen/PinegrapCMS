---
name: change-card-required-fields
description: A change card never empties a field its kind requires (product code, group or event name, all that says who a contact is), and says how many filled fields it empties for good
---

## Can a change card empty a required field? (#22012, PR #22013)
- No. `ws_change_check()` asks `ws_change_required_refusal()` first, for every kind: as it is proposed, as it is applied, for each record of a bulk change, and in the record drawer and a scheduled or flow change, which come through the same check. Before, only a new record was asked.
- The fields are the kind's `required` list in `ws_change_types()`; there is no second list. A kind that gets a required field gets it there.
- Refused with "Product ID / SKU is required": the field by its label.

## What if a required field holds a list? (#22135)
- A new record's check (`ws_change_create_check()`) asks a list for an entry that is not empty (`ws_change_value_filled()`). It was turned into the text "Array": a warning in the log, and an empty list counted as filled in.
- The cart quote's `lines` is the one such field. An empty list never made a card, its own check refused it; it is now refused as a required field left out is.

## How is a list of several read?
- A contact keeps one of its identity fields (`core/contact-identity-doors.md`), counted with what the same change fills.
- Any other list of several is what a new record needs one of. A note's title and text may both be emptied, as on its screen.

## What about the kinds with a check of their own?
- Their screen's or route's check stays and comes after: the store's settings, menu items, folders, campaigns, tasks, boards, design parts. A page's address, an offer's start date, a user's e-mail address are asked there.
- A Data table has one required cell, its key column: refused by `ws_wtable_row_update_check()` at the proposal and at the write.
- The product import was run (2026-12-27), the others read: an empty cell of Import Products or Import Contacts clears nothing on an update; a Data table import refuses a row without its key; a board import leaves out a card without a title and says so.

## What does a card say when it empties fields?
- "This empties 2 filled fields, and that cannot be undone." One record: the amber line on the card, which is also the question before Apply in a channel (`ws_change_empties_line()`, `change_way_back.php`). A bulk change: first in its question (`spec.empties`, counted by `ws_bulk_empties()` at the proposal).
- Nothing where Apply can be undone: bulk cards of tasks and plan items, a person's own plan, a change that is asked every time (`ws_agent_undo_asked()`).
- A date counts, each answer of a form and each cell of a table row counts; an empty choice does not. The bulk count is of all the records reached, also of one that is then refused.

Tests: `tests/workspace_change_required_test.php`, `tests/workspace_bulk_reach_test.php`.

Related: workspace-record-changes.md, workspace-bulk-scope-and-empty.md, workspace-bulk-update-rules.md
