---
name: bug-hunt-areas-note-group-shares
description: Bug hunt of Workspace note group shares (includes/workspace/note_group_shares.php, PR #13625): the four faults it fixed, the issue it opened, what read clean
---

## Which area did this hunt read?
- `includes/workspace/note_group_shares.php` with its callers in `note_groups.php`, `notes.php` (`ws_notes_list()`), `actions.php` and the two screen scripts; tests `tests/workspace_note_group_shares_test.php`. PR #13625.

## What did it fix?
- A member's note in the owner's own shared group was listed loose under Shared with me for the owner, while the folder's count held it: the owner keeps no place of it. `ws_note_groups_shared_with()` now returns those places too and `ws_note_groups_shared_assign()` draws the note in the owner's folder (`shared_group` 0).
- Moving a note between two groups shared with the same person synced the old group first, so the person lost the place they gave the note and its bell lines. `ws_note_group_shares_after_place()` syncs the new group first.
- `ws_note_group_shares` listed every share to anybody who reaches the group, private channel names included. `ws_note_group_shares_shown()` (pure): the owner sees all; others the people and the channels they read.
- The owner dropping a member's note in no group got ok and nothing changed. `ws_note_place()` with no group now takes it out through `ws_note_group_take_out()` when `ws_note_group_kept_by_member()` finds it in an own group.

## What became an issue?
- #13631: the owner moving a member's note into another own group writes an own place there and leaves it in the shared group for everyone else; refuse or take out is a decision.

## What read clean?
- `ws_note_group_share_wanted()` / `_diff()`, the locks (`ws_note_group_shares_note_changed()`, `ws_note_group_shares_forget()`), leaving and taking back (`ws_note_group_unshare()`, `_drop()`), group deletion, the channel card map and the place gate.
- The `note_group_shared` bell line stays after a share is taken back, as `wtable_shared` does: not a fault of this area.
