---
name: bug-hunt-areas-wtable-channel-flow
description: Bug hunt of channel workflow tables (wtable_channel.php) and Run from a workflow table (wtable_flow.php), 2026-12-08: one fault fixed (after column read the place, not the # number), what read clean
---

## What was looked at?
- `includes/workspace/wtable_channel.php` whole: `ws_wtable_home_set_refusal()`, `ws_wtable_home_set_check()` / `_set()` (move, shares dropped, owner taken, log line), `ws_wtables_of_channels()`, `ws_wtables_binned_of_channels()`, `ws_wtable_home_choices()`, the refusal text, the note under the name and the "Belongs to" drawer.
- `includes/workspace/wtable_flow.php` whole: roles, prefill, map, `ws_flow_from_wtable()`, rights, `ws_wtable_flow_create()` (also through the API's `ws_api_wtable_flow()`), notes. The callers in `workspace_wtables.php`; rights read in `wtables.php`. Neither file has a JavaScript twin.
- Tests: `tests/workspace_wtable_channel_test.php`, `tests/workspace_wtable_flow_test.php`.

## What was fixed?
- Run from table: the After row column was compared with the row's place (`position`), while the screen's "#" column shows the stable row number (11.0.183). After a row was deleted or moved, "after 5" drew the arrow from another row, or fell back to the row before, and the notes named rows by numbers the screen does not show.
- Fix: `ws_flow_from_wtable()` now names each row by `ws_wtable_row_label()` (number, else place); a row counts as above when its box is already made, since a moved row's number can be higher than one below it. Test `test_workspace_wtable_flow_after_names_the_shown_number`.

## What read clean?
- Moving: only access owner moves; same home is no change (an archived home included); a channel needs post rights; the 500-table count of the target home; the pointless share removed; taken out, the mover owns it.
- Lists: channel tables only of channels read, binned ones only for managers, choices only unarchived public channels and joined private ones (all writable).
- Flow: person cells are user ids and only members are assigned; days rounded and kept 0-3650; titles and labels cut by the flow's own normalize; the box limit; the save checks run before a dry run.

## What was left, and why?
- `ws_api_wtable_flow_refused()` (`api_wtables.php`, outside the hunt's files) answers every refusal of the save other than 403/404/503 as 422 on field `step`, a 409 of the save included. Small, and not a file of this hunt.
