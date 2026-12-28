---
name: person-assistant-memory-privacy
description: A person's own assistant memory (ws_channel_memory.user_id) in the data export, at an account's deletion and at an erasure; how an erasure searches every memory; the retention line
module: privacy_own_memory
---

## What does the export hold of a person's own memory?
- Rows of record `memory` in the `workspace` section (`pg_privacy_own_memory_export()`, `includes/fn/privacy_own_memory.php`), expired records too.
- The file the person takes by the link of an answered request holds all of it: title, text, tags, project, pinned, dates, who wrote it first and last, and `written_via` (the assistant's name).
- Every other export (the staff's screen, JSON and PDF, a request's "Prepare the answer") holds number and dates only, as for own notes: nobody reads another person's memory. `pg_privacy_own_memory_line()` says so.
- The whole text goes only for the accounts whose own `user_email` is the address the link is sent to (`sent_to` in the meta of `pg_privacy_export_build()`); an account found through a contact or another address gives the short rows.

## What happens to it with the account?
- An account's deletion and an erasure delete it for good (`pg_user_doors_close_queries()`; entry `ws_channel_memory` of `pg_privacy_erase_tables()`, "Own assistant memory" in the dry run), as own notes.
- An erasure also empties the change records (`ws_ai_changes`, kind `memory_record`) of what an assistant wrote or proposed for it, and dismisses the ones that wait (`_pg_privacy_own_memory_changes_empty()`, `privacy_own_talks.php`). A plain deletion touches no change record (`own-talks-of-an-account.md`): the decided ones are emptied after 7 days.
- Taking a person out of the Workspace team (`ws_profiles.excluded`) or changing their role deletes nothing, as for notes: the gate lets nobody read it meanwhile, and coming back brings it back.
- The switch `ws_profiles.assistant_memory` goes with the profile's row at both. The export lists no choice of the profile, so not this one.

## How does an erasure search the memories?
- Kinds of `pg_privacy_ws_names_left_kinds()`: `ws_memory` (the general one), `ws_channel_memory` (a channel's, linked by the channel's number) and `ws_own_memory` (other people's own). Title, text, tags and project are read for the name, the address and the phone number, a number written with spaces or a prefix too (`pg_privacy_number_text_pattern()`).
- A shared number counts only where the erasure takes it as the person's (`pg_privacy_note_numbers()`).
- Read like every kind: at most 2,000 rows, in the panel's own request.

## What is said of another person's own memory?
- Whose it is, and to ask them; never a title, a text, a record's number or how many there are. The figure beside it counts people.
- Only once the erasure has run. The dry run says one sentence, the same whether something was found or not: a dry run is free and leaves no trace, so naming people there would let anybody ask what a colleague's memory holds.
- The audit line keeps how many people, not who.

## What does "How long we keep data" say?
- One row, "Assistant memory": kept until deleted; a record with an expiry date goes 30 days after it (`PG_PRIVACY_MEMORY_DAYS`, the days of `ws_memory_sweep()`, held together by a test).

Tests: `tests/privacy_own_memory_test.php`.

Related: docs/memory/workspace/channel-memory-kinds.md, docs/memory/core/erasure-own-notes-profile.md, docs/memory/core/erasure-workspace-names.md, docs/memory/core/account-own-workspace-rows.md
