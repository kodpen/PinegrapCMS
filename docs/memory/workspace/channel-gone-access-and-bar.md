---
name: channel-gone-access-and-bar
description: A deleted account's access on Workspace channel groups and its face on a discussion's bar: where both are cleared, the rows of accounts deleted before, what does not go through it
---

## Where does a deleted account's access on a channel group go?
- `ws_channels_user_deleted()` (`includes/workspace/channel_gone.php`) deletes its rows in `ws_channel_group_access`, also when it was in no channel. Before, the row stayed: the key beside the group counted it and the group's access listed it as "Former member" (#17881).
- Why it matters: MySQL 5.7 hands the highest id out again after a restart, and a new account with that id would come into every channel of the group.
- No `workspace.channel_group.access_changed` event is sent for it.

## Which ways of deleting an account go through it?
- `pg_user_delete()` (Edit User, the user list, the users API) and the erasure of personal data (`_pg_privacy_erase_apply_user()`).
- Not the undo of a user import (`includes/import/write_user.php`): it deletes only accounts nobody ever signed in to.

## What about accounts deleted before?
- `ws_channels_owner_gone_pass()` (step 11.0.332) deletes the access rows whose account is gone, beside the memberships; a rerun finds none. A database that ran the step before this was added keeps them until the step is run again (`release/rerun-upgrade-steps.md`).

## Why did a deleted person stay on a discussion's bar?
- An open screen draws a message again only when `ws_messages.touched_at` moves. `ws_channels_user_deleted()` now touches the discussed message (`ws_threads.message_id`) for each discussion the account leaves, as `ws_channel_leave()` does; before, the face and the count stayed until the page was loaded again (#17882).

Related: docs/memory/workspace/channel-gone-person.md, docs/memory/workspace/workspace-channel-group-events.md
