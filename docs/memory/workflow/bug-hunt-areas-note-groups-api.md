---
name: bug-hunt-areas-note-groups-api
description: Bug hunt of note groups in the external API and MCP (api_note_groups.php, 2026-12-08): lock gaps on place, get and delete, member counts fixed; what read clean and what was left
---

## What was read?
- `includes/workspace/api_note_groups.php` (all eight routes), the store it calls (`note_groups.php`: save, order, delete, place, places map), the share reach and gate (`note_group_shares.php`), the lock helpers it should call (`note_lock.php`), the panel actions in `includes/workspace/actions.php` for comparison, and `tests/workspace_api_note_groups_test.php`.

## What was fixed?
- Place (`POST /workspace/notes/{id}/group`): an own shared note went into the owner's locked group and kept its shares, so colleagues still read a note behind the lock. Now 403 `forbidden` (field `group_id`) for that move, and `ws_note_lock_place_after()` runs after every move as in the panel.
- `GET /workspace/note-groups/{id}` on the owner's locked group gave `note_ids` and the real `note_count` while the listing hid them; now none and 0 (`ws_api_note_group_lock_closed()`).
- Delete of the owner's locked group let its notes out from behind the lock without the PIN; now 423 `note_locked`.
- A member's `note_count` counted notes the group never shared with them (locked, or shared with the owner only); now counted as Shared with me counts.
- Details and the current rules: `workspace/workspace-note-groups-api.md`.

## What read clean?
- Owner-only rename, recolour, delete (`ws_note_group_for()`), name trimming and the 100-character limit, the 200-group limit, order merging of a stale list, the check → dry run → write order, 404 for groups not reached, the place gate of shared groups (403) and the 422 for a group not reached.

## What was left, and why?
- The screen deletes a locked group with the lock closed: panel code outside this area, issue #14329.
- The create route answers 409 `limit_reached` while `api_error_catalogue()` lists `limit_reached` as 422 for assistant jobs: a client reading the catalogue gets the other meaning. Changing either status is a contract change, not fixed in a hunt.
