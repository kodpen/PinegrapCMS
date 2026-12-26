---
name: erasure-workspace-copies
description: What a personal data erasure empties in the Workspace: proposed changes, the decision line under a card, assistants' job records, and the list of messages, tasks and comments that stay
module: privacy_ws_records
---

## What does an erasure empty in the Workspace?
- Architect (2026-12-26): an erasure empties the copies of the record it can find exactly. Found means by the record's number, never by a search for the name.
- A change an assistant proposed to the contact (`ws_ai_changes`, `record_type` contact) keeps who, when, the kind, the action and the names of the fields. Values, reason, snapshot and error text go.
- A bulk change loses the rows of the erased contact alone; when it was of nobody else, it is emptied whole. Its shared reason and value stay for the others.
- A pending change is set aside by the person who erases. An emptied one cannot be applied or undone, and its card says "The contact was erased. The values of this change are no longer kept."
- The line the system posts when a change is applied or undone keeps who, when and the kind of change, with the record's tag (`ws_change_unnamed_text()`). Its copy in a discussion's channel, a forwarded copy and a highlight follow it.
- An ERP account the erasure empties (`is_person` 1, `account_ids`) goes the same way; an account it keeps keeps its changes. A "new contact" change is found by the made record's number once applied; before that by an e-mail or phone only the person has, with no name but theirs (`pg_privacy_ws_new_is_persons()`). One of another name stays.

## What becomes of an assistant's job on the person's record?
- Its row (`ws_assist_items`) keeps the number, the state and when; the title reads "Deleted record (Contact #N)", an account's "Current account #N"; question, answer and note go. In the job's log (`ws_assist_jobs.log`) that record's lines alone lose their words.
- An open question is closed as "Leave it" does: the record is "Nothing to do", the job settles and its flow goes on. The job record says "Question closed by a personal data erasure", with the name of whoever erases.
- While the assistant is at work on the record, or on a request that is no single record's, the section fails and is finished later.
- A flow run about the person is cancelled first (`ws_flow_runs_open` stands before `ws_assist_items`), so a job's end never moves it on.

## What stays?
- The conversation: what people and assistants wrote.
- What cannot be told from other people's is said on the screen where the site has such a record (`pg_privacy_ws_left()`): waiting "new contact" changes, the shared words of a bulk change, results of ended flow runs (30 days), assistants' notes; sent e-mails always.
- The tag stays as a number (`ws_refs`); it reads "Deleted record" and has no link.
- Merging two contacts moves the changes to the kept one (`pg_contact_holders()`); only an erasure empties them.

## How does staff find what stays?
- "What stays in the Workspace" on the result of "Erase personal data", and the answer of an erasure request, list what tags the contact, up to 200 of a kind.
- A place is listed only for a reader who may open it (`ws_record_refs()`): Workspace right, private channels and closed mailboxes included. The erasure's audit entry keeps the count alone.
- The system's own emptied line is not listed.
- Tags are read before the contact goes.

## What must a change here keep?
- An emptied row carries `{"erased":true}` in `snapshot` (`ws_change_erased()`) and is not looked for again, so the decision line is written before the row: an erasure cut short finds both when it is finished.
- A bulk change is emptied under the lock its applying takes (`pg_ws_bulk_<id>`); when it is being applied the section fails and is finished later (core/privacy-erasure-can-be-finished.md).
- A new column of `ws_ai_changes` that holds words is added to `_pg_privacy_ws_change_write()`; `tests/privacy_ws_records_test.php` runs every status.

Related: core/personal-data-erasure.md, core/erasure-own-notes-profile.md
