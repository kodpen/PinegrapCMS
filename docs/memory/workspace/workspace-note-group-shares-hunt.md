---
name: workspace-note-group-shares-hunt
description: Bug hunt of shared note groups (2026-12-17): files read, the owner's folder count and a purged thread's group shares fixed, what read clean, what was left
---

## What was read?
- `includes/workspace/note_group_shares.php` whole; the group actions in `includes/workspace/actions.php`; `ws_note_place()` / `_check()`, `ws_note_groups()`, `ws_note_places_forget_reader()` in `note_groups.php`; `ws_note_access()`, `ws_note_unshare()`, the share, delete, move-to-channel and deletions code in `notes.php`; the lock's share calls in `note_lock.php`; the counts in `api_note_groups.php`; the bell lines in `notify.php`; `assets/js/workspace_note_group_shares.js`.

## What was fixed?
- The owner's count of an own shared group counted every place in it, so a member's note locked by that member (kept back from the group's shares) still counted: the folder said 3 and listed 2, and told of a note the owner may not read. `ws_note_groups()` and `GET /workspace/note-groups/{id}` now count with `ws_note_group_owner_count_sql()`: the owner's own places and the members' notes passed on to the owner.
- A group shared in a discussion thread kept its `ws_note_group_shares` row when the thread was purged (`ws_threads_purge()` deleted only the note share rows): the Share dialog listed a nameless share, the group stayed marked shared and each sync wrote rows for the dead channel again. The purge now calls `ws_note_group_shares_channel_gone()`. Rows already left on a site stay until the owner stops that share.
- Tests: `tests/workspace_note_group_shares_hunt_test.php`.

## What read clean?
- Rows left behind: a note moved out, taken out, deleted or moved into a channel, a share taken back, a person leaving, the group deleted or locked all end in `ws_note_group_share_sync()` or delete the rows outright.
- A person shared directly and through the group: each is its own row; `ws_note_unshare()` refuses a `via_group` row, the sync never touches `via_group = 0`; places and sync deletions (`ws_note_deletions_unkept()`) keep the note while either share is left; bell lines about a note show only while it is readable.
- Rights: reach, place and take-out refusals; only the owner shares (`ws_note_group_for()`), a non-owner stops only their own share; channel reach is asked live through `ws_can_read_channel()`, so leaving a channel or a guest's reach needs no clean-up; a channel's card lists only notes the viewer reads.
- The note's files follow through `ws_note_folder_sync()` on every row written or deleted (view rights only, so a changed right needs none).

## What was left, and why?
- A member downgraded to read cannot take their own note out through the group's menu (take out is refused for `view`), though moving it to no group or another own group works: harmless, not changed.
- The owner of a group who leaves the team or is deactivated keeps it shared, as direct note shares do: the account rules decide that for all notes.
