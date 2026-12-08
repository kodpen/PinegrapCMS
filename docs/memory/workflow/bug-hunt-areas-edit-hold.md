---
name: bug-hunt-areas-edit-hold
description: Bug hunt of the edit hold (an agent waits while its message is edited, edit_hold.php and its workspace.js calls): what was read, the two faults fixed, what was left and why
---

## What was read?
- `includes/workspace/edit_hold.php` whole; its callers read only: the `ws_edit_hold` action (`actions.php`), `ws_message_edit()` (`messages.php`), the knock and expiry (`agent_queue.php`), Pinegrap AI's picker (`ai.php`), the file-group hold (`fn/ws_file_groups.php`).
- `workspace.js`: `editHoldStart()`, `editHoldBeat()`, `editHoldEnd()`, the save in `send()`, `cancelCompose()`, the beat from `keepDraft()` (plain and rich box both fire `input`).
- `tests/workspace_agent_edit_hold_test.php`, the decision `decisions-made-workspace-14.md`.

## What was fixed?
- Closing the edit box, or saving, knocked an application agent's push door for every queued or sent request of the message, held or not. Closing after the two minutes ran out knocked a second time (the expiry had knocked already); a save knocked a request no hold had reached. A routine's address starts a new run per knock, so one request started two runs.
- Now `ws_edit_hold_release()` knocks only rows with `held_until` > 0 (`ws_edit_hold_held_rows()`, pure, tested) and a cancel with nothing held changes nothing.
- Saving the edit box with the same words wrote `edited_at`: the message showed as edited, Pinegrap AI and model agents started their run over, and an application agent or Claude had its answer refused `409 edited`. Now `ws_message_edit()` returns before writing when the text is unchanged and ends the hold as a cancel.

## What was left, and why?
- A save in the same second as the claim: `edited_at > claimed_at` misses it, `>=` would refuse a push-door agent that claimed the new words in that second. Neither is clearly right; left.
- Opening the edit box of a file group's head while its files still arrive: a cancel ends the files' hold too. Rare; one column carries both holds.
- A push agent's request whose hold ran out while no screen waits is knocked at the hourly job; pollers see it at once. As built (`agent-edit-hold.md`).
