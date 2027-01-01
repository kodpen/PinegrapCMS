---
name: workspace-change-names
description: What a change card and its decision call their record: a booking's customer left out, a channel, file or note named to its readers only, a bulk change's summary
---

## Which decisions leave values out?
- The rule: what a channel is told about a change never holds more than each of its readers could open on the record itself.
- `ws_change_decision_private()`: contact, booking and current account (its tax number, phone and credit limit; PR #17623), an account being its tag. Every member of the channel reads the decision. A contact is its tag; a booking its number, service, time and staff member (`ws_assist_up_record_label()`), else "Booking #12", its status and what a move changed (`ws_change_decision_open()`).
- Which field gives its value, its label alone or nothing, for every text a channel reads: `workspace-channel-told-changes.md`.

## How is a record without a tag named in the decision?
- By the name the change gives it, else the one it held (`ws_change_name_after()`), else `ws_assist_up_record_label()`, else kind and number ("Gift Card #4"). The person's own status and quiet hours have no number. Before, a change that left the name as it was read "“” (Tax Zone) was changed" (#17548).
- Where it is named: where every reader of the channel could open it (`channel-readers-open-record.md`), asked by `ws_change_decision_named()`; elsewhere by kind and number, an e-mail conversation and what is kept in a channel by its kind.
- A decision that names its record by kind and number lists which fields changed and no value, before or after (`ws_change_decision_changed()`); a name the change gives is a value too. A new or a deleted one gives its kind and number, nothing of its content.
- An undo names its record as the decision does (`ws_change_undo_name()`): a tag stays a tag; one taken away goes by name and number, or by kind and number where the decision may not name it or the kind is private; a submitted form taken away is always "Form #12".

## What does a bulk change say?
- `ws_bulk_summary()`: for a private kind, records some reader of the channel could not open and a field told without its value, the fields, the number of records and the kind ("E-mail: changed on 12 records (Contact)"); no value and no search words. New records are counted alone.
- The card's summary (`ws_bulk_present()`) holds the values and the search words; `ws_changes_map()` gives it to the readers of the values only.

## How does a card name what it is about?
- An update without a tag names its record through `ws_change_reader_name()`, each kind behind its own gate (`ws_note_for()`, `ws_can_read_channel()`, `ws_flow_for()`, `ws_wtable_access()`, `ws_change_allowed()`); a locked note through `ws_note_lock_name()`.
- A comment is named by its words, an address not found by its path (#24323). Before, the card that answers or hides a comment had an empty heading.
- A field holding a number points at a channel, a file, a note, a note group, a page, a menu, its item or a folder by `ws_change_points_to()`: its name, before and after, for a reader who may see it, its number for the others (`ws_change_point_show()`); the API gives the same words. In the decision a channel and a file are tags, which each reader reads by their own rights (#17544).
- A new kind with such a field, or without a tag, gets its line in these functions.

## Does a scheduled action keep the same rule?
- Yes: what the channel of a scheduled action reads of a change it made names the record and lists its values as a decision does, by the same functions (`ws_scheduled_change_said()`, `scheduled.php`, PR #18897): its message, the line of the run, and `{{result}}` in a follow-up.
- The Site Log line (managers) keeps the whole sentence, and so does a flow's box without a channel (`workspace-flows-change-box.md`).

## Where is it tested?
- `tests/workspace_change_names_test.php`, `tests/workspace_scheduled_change_said_test.php`.

Related: channel-readers-open-record.md, workspace-channel-told-changes.md, workspace-change-readers.md, workspace-change-moves.md, workspace-change-proposal-display.md, workspace-create-contact-row.md, pinegrap-ai-agenda-writes.md
