---
name: assistant-note-writes
description: Pinegrap AI proposes a note kept in a group, moved, shared to change, deleted or copied; a channel note; a Word file in a channel; note groups (PP5g notes part); the lock; permissions; Claude's routes
---

## What can Pinegrap AI write in notes?
- Through `propose_change`, as kinds of `ws_change_types()` added by `ws_ai_nk_kinds()` (`includes/workspace/ai_note_kinds.php`, joined through `ws_ai_wk_kinds()`), applied by the person who asked with the notes screen's and the Site API's checks (`ws_ai_nk_check()`):
- `note_keep` update, one move a change (`ws_ai_nk_keep_move()`): `group_id` (0 for none) as Move to group; `channel_id` moves an own note into a channel (`ws_note_move()`); `share_channel_id` with `can_edit` sets the "posters may edit" switch of a channel it is shared in. `note_keep` delete: `ws_note_delete()`, its owner only.
- `note_copy` create (`note_id`): a channel's note copied into the person's own notes.
- `channel_note` create (`channel_id`, `title`, `body` in Markdown): `ws_note_channel_write()` with its card.
- `note_word` create (`channel_id`, and `note_id` or `title` + `body`, never both): a Word file posted in the channel (`ws_note_card_word()` / `ws_note_channel_word()`).
- `note_group` create, update, delete (`name`, `color`, `position` 1 the first, `ws_ai_nk_group_order()`); a delete keeps its notes, in no group.

## How does the notes lock stay shut?
- A note behind the person's lock is refused whether the lock stands open or not (`ws_ai_nk_note()` asks `ws_note_behind_lock()`); a locked group is refused for a change and as a note's target (`ws_ai_nk_group()`).
- read_record type note marks `note_keep:ID` and the asker's unlocked groups `note_group:ID` (`ws_ai_nk_seen()`, its list under `groups`) only after a locked note has returned with its title alone, so propose_change never takes a locked note's id.

## Which are asked every time?
- A move into a channel (tier 3 field) and every delete (`ws_change_tier()`). `channel_note` and `note_word` are classed `asks` in `ws_talk_leave_kinds()`: a post in a channel tells its members. The rest are `may`.

## Which permission does it ask?
- workspace:read and workspace:write for each kind (`ws_ai_nk_scopes()`, merged into `ws_ai_wk_scopes()`), so `ws_ai_wk_scope_refusal()` names the permission and the Pinegrap AI row of Site Settings > Assistants and agents.

## What does Claude use?
- Its routes: `workspace.notes.place`, `.move`, `.copy_mine`, `.delete`, `.word.send`, `workspace.channels.notes.create`, `.word`, `workspace.note_groups.*`; `workspace.notes.channel_edit` stays the person's own word. `workspace.changes.propose` takes the same kinds.

## What is not done yet?
- The check at proposal time: `ws_change_check()` (`changes.php`) has no case for these kinds, so a refusal shows when the change is applied (each writer asks `ws_ai_nk_check()` first). The case lines wait for `changes.php` to be free.
- A `note_keep` update, and a `note_group` moved by `position` alone, cannot be proposed yet: #17542.
- A plan item changed or deleted, the asker's status and quiet hours: the next part of PP5g.
- PR #17395 (PP5g, notes part).

Related: pinegrap-ai-agenda-file-note-hunt.md, pinegrap-ai-workspace-writes.md, pinegrap-ai-workspace-writes-more.md, pinegrap-ai-parity-writes.md, docs/memory/plans/pinegrap-ai-claude-parity-steps-7.md
