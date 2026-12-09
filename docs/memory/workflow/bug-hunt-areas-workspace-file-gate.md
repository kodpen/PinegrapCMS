---
name: bug-hunt-areas-workspace-file-gate
description: Bug hunt of who get_file.php serves a Workspace channel's or note's file to (2026-12-09): what was read, the three faults fixed (PR #14652), what was read clean and why
module: workspace_file_gate
---

## What was read?
- `includes/fn/workspace_file_gate.php` (`pg_ws_channel_file_verdict()`, `pg_ws_note_file_verdict()`), the workspace, note and notes-lock blocks of `get_file.php`, `tests/workspace_channel_file_gate_test.php`.
- Against them: `ws_can_read_channel()`, `ws_rights()`, `ws_audit_open()`, `ws_direct_can_read()` (`includes/workspace/access.php`), `ws_note_access_of()`, `ws_note_readers_of()`, `ws_note_folder_sync()` (`notes.php`), `ws_folder_grant()` / `ws_folder_revoke()` (`files.php`), `ws_note_lock_folder_closed()` (`note_lock.php`).
- Cases: a role-0 administrator, a manager "Not in the team", a member who left the channel, an archived channel, the inspection switch, a note shared with a person or channel, a locked note group, a file reached through two places, the refusal's answer.

## What was fixed (PR #14652)?
- A channel's own note: its file was asked of the channel's member list, so the team outside a public channel (and staff who opened a private channel for inspection) got 404 or 403 for the pictures of a note they read. Now asked as a file of that channel (`workspace/workspace-file-address-gate.md`).
- Out of the team: a user whose Workspace right was taken stays among the channel's members and keeps the folder's view right the channel or note gave, so they opened its files by address; a manager "Not in the team" opened the files of notes they read. Now refused (`pg_ws_file_team()`).
- The refusals (404) carried no `Cache-Control: no-store`, unlike the chat attachment's: a CDN caching by extension could keep one person's refusal and serve it to the readers.

## What was read clean, and why?
- Leaving a channel or note: `ws_folder_revoke()` takes the folder right at once; staff are refused by membership.
- An archived channel is still read by its readers (`ws_can_read_channel()` does not ask `archived_at`), and its files open alike.
- The inspection switch: only a private channel can be opened (`ws_channel_audit_open()`), never a mailbox room or direct message; get_file asks the same session flag and staff check as `ws_audit_open()`.
- A locked note group: `ws_note_behind_lock()` asks the reader's group places, and the lock check runs after every other note answer, a channel's file verdict included.
- A role-0 administrator gets nothing by rank in channels and notes (decision of #11476); only the team chat's attachment opens to role 0.

## What was left, and why?
- A direct message's files still open to its two people while the chat (and so direct messages) is switched off: harmless to the two who already held them, and the switch hides the screens, not the files.
- An old `ws-` attachment (no folder) answers a visitor not signed in 404 instead of the sign-in page: files from before 4.82, seen in the panel signed in.
