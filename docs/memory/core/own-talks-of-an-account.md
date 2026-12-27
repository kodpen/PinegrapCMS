---
name: own-talks-of-an-account
description: A person's conversations with the assistants at an account's deletion, at an erasure and in the data export; the job's sweep of talks whose account is gone
module: privacy_own_talks
---

## What happens to the conversations when the account goes?
- `pg_privacy_own_talks_erase()` (`includes/fn/privacy_own_talks.php`) deletes them whole, from `pg_user_delete()` and, through `pg_privacy_own_talks_erasure()`, as the entry `ws_own_talks` of `pg_privacy_erase_tables()` ("Own conversations with assistants" in the dry run): the talk, its lines, its kept conversations, its folder. What of a line goes and stays is in `workspace/assistant-conversation-deleted.md`; the bare token numbers of the requests stay.
- Architect (2026-12-27): an applied change keeps its values, its reason and its date when the person deletes a conversation. An erasure empties the reason (`core/erasure-workspace-copies.md`), and the summary of a Studio page proposal by the same rule. A plain account deletion leaves it: it touches none of the person's change records.
- Also with an assistant that is switched off or removed.
- Architect (2026-12-27): a running request never holds an account's deletion or an erasure up. It is cancelled; an answer that comes after finds its request closed.
- In a deletion they go before `ws_channels_user_deleted()`: leaving would write a line into each talk.
- A file in the talk's folder that something else uses stays there, closed to everybody but an administrator (`ws_folder_left_behind()`), in a folder named "Files of deleted conversations (N)".
- Edit User's Delete and Delete Selected say before the delete: "Conversations with assistants are deleted for good: 3."

## What of talks left by earlier deletions?
- `pg_privacy_own_talks_sweep()`, in the Workspace's scheduled job, takes five talks a run and writes one Site Log line with the count. It stays in the job: a deletion cut short is finished by it.
- Architect (2026-12-27): only where the account's row is really gone, never for one that is closed or switched off.
- The upgrade's step `upgrade_2026_11_0_talks_of_gone_accounts()` (11.0.444) only counts them and says so in its summary.

## What does the export hold?
- Rows of record `conversation` in the `workspace` section, one for each kept part and one for that of now.
- The file the person takes by the link sent to the account's own address holds assistant, name and text ("You" and the assistant, each with its time). Every other export holds number, dates and line count only, as for own notes and memory; `pg_privacy_own_talks_line()` says so.
- A tagged record reads as a word of its kind; a deleted line is not in it.

Tests: `tests/assistant_conversation_delete_test.php`.

Related: core/account-own-workspace-rows.md, core/person-assistant-memory-privacy.md
