---
name: result-disabled-asker
description: A poll's or an approval's result when the asker's account is disabled: a system line in place of a decision in their name, and no note on the approval's task
---

## Who writes the result when the asker's account is disabled?
- The system, as for an asker who left the team: nothing is written in a disabled account's name (`core/user-disabled.md`). `ws_poll_close()` (`interact.php`) and `ws_approval_settle()` (`approvals.php`) ask `pg_user_id_is_disabled()` for `created_by` and fall to `ws_message_system()` with the same words.
- That line is a system message, so it is no decision and an approval's is not locked. The poll or request itself closes with its outcome as always.
- An application's poll or request has its owner in `created_by`: with the owner disabled its result is the system's line too.
- The note an approval leaves on its task (`ws_approval_task_note()`, `approval_guests.php`) is not written.

## What was the symptom?
- `ws_viewer()['member']` stays true for a disabled account, so "Poll result: …" and "Approved: …" appeared as decisions of a person whose account was disabled (#18297). Tests: `tests/workspace_result_disabled_asker_test.php`.
