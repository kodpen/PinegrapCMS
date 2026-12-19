---
name: scheduled-disabled-creator
description: A disabled creator's own scheduled action or message: left out of the timed run and event watcher, skipped on other starts, row kept for re-enabling
---

## What happens to a disabled creator's scheduled action?
- Nothing runs in a disabled account's name (`core/user-disabled.md`). The timed run (`ws_scheduled_run()`, `ws_scheduled_due()`) and the event watcher (`watch.php`) leave out a row whose creator has `user.user_disabled_at > 0`: `ws_scheduled_creator_enabled_only()` on the pure `ws_scheduled_creator_enabled_where()`. Scheduled messages wait the same way.
- A start by hand or from a chain reaching `ws_scheduled_execute()` is skipped (`ws_scheduled_creator_disabled()`) with "The one who wrote it is no longer on the staff."; the action and its follow-ups do not run.

## Is the row changed?
- No. A skipped run keeps the status and next time it had (`ws_scheduled_held_finish()`), unlike a creator who left the staff, whose run fails. Enabling the account carries it on; a one-time action past its time runs at the next pass.

## And a flow's anchor?
- Not by this: `ws_flow_anchor_start()` refuses a disabled owner and the flow's runs show it (`flow-disabled-owner-hunt.md`).

## Tests?
- `tests/workspace_flow_disabled_owner_test.php`.
