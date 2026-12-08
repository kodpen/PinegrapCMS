---
name: bug-hunt-areas-channel-access-icons
description: Bug hunt of channel access in the API (kind, join, clear, version rename) and a channel's own icon (2026-12-08): two fixes, what read clean, issue #14415 left for workspace.js
---

## Which area was it?
- The four person-only routes of `api_channel_access.php` (`workspace-api-channel-access.md`) and a channel's own icon: `channel_icons.php`, `ws_channel_icon()`/`ws_channel_kind_icon()`, the picker `iconPicker()` / `channelLook()` in workspace.js, and every place the icon is drawn (`workspace-channel-icon.md`).

## What was fixed?
- A channel chip and the # picker's channel rows (`ws_refs_resolve()`) drew a plain hash for a guest's room or a customer's channel with no chosen icon, while the sidebar, header and Ctrl+K drew its door or customer icon. They now read `ws_channel_ref_icon()` (icon and corner mark, `ws_channel_icon()`).
- Refused 403 on `POST /workspace/channels/{id}/eras/{number}` said "can clear its conversation"; it now says "can rename a version of its conversation".

## What read clean?
- Each route: person only before the dry run, the panel's checks (`ws_can_change_channel_kind()`, `ws_can_clear_channel()`) before the stop, `ws_api_channel_kind_forecast()`, join refused on anything but a public channel, the version number's 404, nothing to clear 422.
- Joining an archived public channel is allowed in the API as in the panel (`ws_channel_join()` does not ask); left as the panel does it.
- Icon list, `ws_channel_icon_check()` (empty clears, off-list refused), the badge, the brief's `icon_chosen`, the template look, the API's `icon` enum, the picker's search, keys and "none" cell.

## What was left?
- #14415: the new-channel form opened from a customer record shows a hash in the picker where the channel gets its customer icon (`channelForm()` in workspace.js, held by open PRs then).
