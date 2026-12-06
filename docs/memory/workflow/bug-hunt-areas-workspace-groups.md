---
name: bug-hunt-areas-workspace-groups
description: Hunt of 2026-12-05 on the Workspace channel groups and the colour palette (includes/workspace/groups.php): what was read, the two faults fixed, what was left
---

## What was the area?
- `includes/workspace/groups.php`: the palette of 20 colours a channel or a group takes, the groups of the channel list (save, move, Take the group away), access on a group and how channels follow it, the webhook narrowing to a group and the group events.
- Read with the panel actions (`ws_group_*` in `actions.php`) and the API routes that call it; no browser run.

## What was fixed?
- Take the group away: the groups inside it moved up kept their sorts of the level below, so they were read in among the groups already there (ties by name), not where the removed group stood. Now `ws_group_remove_order()` puts them at its place in their own order and the level is numbered again.
- The channel line "Access on the group “…” brought … into this channel." named the first person's group for everybody, though access on a group above brings people too. Now one line for each group (`ws_group_added_by()`).
- Tests: `tests/workspace_channel_groups_test.php`.

## What read clean?
- The palette checks (`ws_palette_place()`, `ws_palette_place_of()`), the depth and cycle refusals, the stale `before_id` refusal, the sync split (owner and self-joined members never taken out), the move, remove and access plans, the group event payloads and their routing.

## What is left?
- The palette tones: some (Ochre, Olive) hold white text below 4.5:1, though the comment says they are dark enough. Changing a tone is a look decision, not a hunt's fix.
- `ws_channel_move_group()` answers a staff member moving a guest room or mailbox room "Only staff can arrange…"; the screen never offers the move there (`can_group`), so it was left.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workspace/workspace-channel-group-events.md
