---
name: bug-hunt-areas-message-reactions-polls
description: Bug hunt of a message's reactions, checklist ticks and polls (interact.php, 2026-12-08, PR #14248): four faults fixed, one guest-page twin as an issue, what read clean
---

## What was the area?
- `pinegrap/includes/workspace/interact.php` and its tests (`tests/workspace_interact_test.php`, the poll tests): an emoji reaction, a checklist's ticks, a poll's votes, its change, its closing and the result written into the channel.

## What did it fix?
- A poll of an earlier version of a cleared conversation closed by its time and wrote its result into the conversation of now: `ws_polls_autoclose()` now skips the polls at or below the channel's floor.
- A poll change that listed one option id twice wrote the later label over the earlier, so a voted option was renamed past the check that keeps it: `ws_poll_edit_check()` refuses it (`ws_poll_option_id_repeated()`).
- A panel vote for an option the asker had just left out answered ok and deleted the voter's earlier vote: `ws_poll_vote_choice()` refuses it with "That option is no longer in the poll.".
- Once a message carried 20 different emoji, nobody could add themselves to an emoji already there: `ws_reaction_over_cap()` refuses only a new, twenty-first emoji.
- Rules as they are now: `workspace/message-interact-rules.md`.

## What became an issue?
- #14246: the guest page's `ws_guest_vote()` (guests.php, outside the area) takes a guest's vote back the same way.

## What read clean?
- `ws_reaction_valid()`: every emoji the picker offers (`EMOJI` in workspace.js, 526) passes; the column is `utf8mb4_bin`, so an emoji matches exactly.
- The checklist pattern of `ws_checklist_items()` is the one the renderer (`render.php`) and the editor draw, code fences included, so a tick's item number is the drawn line's.
- `ws_checks_remap_rows()` / `_in()` keep who ticked through an edit; `ws_check_check()` refuses earlier versions and items no longer listed.
- `ws_poll_result_tally()`, the tie and no-vote lines, the decision in the asker's (or the agent's) name, the closing race guarded by `closed_at = 0`, the deleted-question close, the agent question's settle and close refusals, the question ring.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workspace/message-interact-rules.md
