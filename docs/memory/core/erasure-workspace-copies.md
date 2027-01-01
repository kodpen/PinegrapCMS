---
name: erasure-workspace-copies
description: What a personal data erasure empties in the Workspace: proposed changes, the decision line under a card, assistants' job records
module: privacy_ws_records
---

## What does an erasure empty in the Workspace?
- Architect (2026-12-26): an erasure empties the copies of the record it can find exactly. Found means by the record's number, never by a search for the name.
- A change an assistant proposed to the contact (`ws_ai_changes`, `record_type` contact) keeps who, when, the kind, the action and the names of the fields. Values, reason, snapshot and error text go.
- The same goes for a change to one of the person's submissions (`form`, `record_new`), orders, returns, bookings and their account, by the numbers the erasure takes (`pg_privacy_ws_records()`). Before, such a card kept every answer of a deleted submission and the note an order had lost.
- A change to an order or a return that waits and writes none of the fields the erasure empties (shipping, a refund) waits on, without its reason (`pg_privacy_ws_goes_on()`).
- A bulk change loses the rows of the erased contact alone; when it was of nobody else, it is emptied whole. Its shared reason and value stay for the others.
- A card of numbered rows (payment reminders to many accounts, `scope` `work`) keeps the rows' numbers in its lists: each row names its record, a left out one in `about` (`pg_privacy_ws_bulk_numbered()`).
- A pending change is set aside by the person who erases. An emptied one cannot be applied or undone, and its card says "The contact was erased. The values of this change are no longer kept.", a record's "The person in this record was erased. …".
- The line the system posts when a change is applied or undone keeps who, when and the kind of change, with the record's tag (`ws_change_unnamed_text()`). Its copy in a discussion's channel, a forwarded copy and a highlight follow it.
- An ERP account the erasure empties (`is_person` 1, `account_ids`) goes the same way; an account it keeps keeps its changes. A "new contact" change is found by the made record's number once applied; before that by an e-mail or phone only the person has, with no name but theirs (`pg_privacy_ws_new_is_persons()`). One of another name stays.

## What becomes of an assistant's job on the person's record?
- Its row (`ws_assist_items`) keeps the number, the state and when; the title reads "Deleted record (Contact #N)", that of a record that stays "Current account #N", "Order #N"; question, answer and note go. In the job's log (`ws_assist_jobs.log`) that record's lines alone lose their words.
- An open question is closed as "Leave it" does: the record is "Nothing to do", the job settles and its flow goes on. The job record says "Question closed by a personal data erasure", with the name of whoever erases.
- While the assistant is at work on the record, or on a request that is no single record's, the section fails and is finished later.
- A flow run about the person is cancelled first (`ws_flow_runs_open` stands before `ws_assist_items`), so a job's end never moves it on.

## What must a change here keep?
- An emptied row carries `{"erased":true}` in `snapshot` (`ws_change_erased()`) and is not looked for again, so the decision line is written before the row: an erasure cut short finds both when it is finished.
- A bulk change is emptied under the lock its applying takes (`pg_ws_bulk_<id>`); when it is being applied the section fails and is finished later (core/privacy-erasure-can-be-finished.md).
- A new kind of change about a person's record: a row of `pg_privacy_ws_records()` and its name in `ws_change_erased()`.
- No retention rule reaches these cards (`pg_privacy_rules_never_entries()`): only an erasure empties them.
- A new column of `ws_ai_changes` that holds words is added to `_pg_privacy_ws_change_write()`; `tests/privacy_ws_records_test.php` runs every status.

Related: core/erasure-workspace-stays.md, core/personal-data-erasure.md, core/erasure-own-notes-profile.md
