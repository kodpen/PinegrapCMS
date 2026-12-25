---
name: channel-pin-archive-hunt
description: Bug hunt of a Workspace channel's pin, archive switch, reactions and scheduled messages (2026-12-15): a message pinned again stayed closed, archiving again wrote a second line
---

## Which area was read?
- `includes/workspace/pins.php`, `ws_channel_archive()` and `ws_channel_leave()` in `channels.php`, the reactions and polls of `interact.php`, `scheduled_messages.php`, the task reminder checks of `reminders.php`, `digest_ai.php`, the preview helpers of `files.php`, `ws_can_post_channel()` / `ws_can_manage_channel()` in `access.php`.

## What was fixed?
- A reader who closed a pin never saw that message pinned again: the closed pin is kept as the message id (`ws_channel_members.pin_hidden`), so pinning A, then B, then A again (or taking A off and pinning it again) left A closed for them. `ws_channel_pin_message()` now clears `pin_hidden` for that message when it pins it (`tests/workspace_pin_panel_test.php`).
- The panel's archive switch (`ws_channel_archive` action) archived an archived channel again, or brought back an open one: a second "archived this channel" or "brought this channel back" line, and `archived_at` moved. `ws_channel_archive_changes()` (pure) makes it a no-op, as `PATCH /workspace/channels/{id}` already behaved (`tests/workspace_channel_archive_test.php`).
- What becomes of its links when it is brought back: `channel-back-asks-links.md`.
- No screen brings several channels back at once. Whoever adds one asks about the links once: one window, the list grouped by channel, one tick for all.

## What read clean?
- Reactions: emoji check, the cap of 20 different emoji, refused in an archived channel, an earlier version, a deleted or system message; the map's `mine`.
- Polls: vote state, choice of options no longer in the poll, close by its maker or a channel manager.
- Scheduled messages: own rows only, refused while being posted, server-clock "In an hour", the year limit, the parent in the same channel, the rate-limit wait.
- Task reminders: a cleared due date clears the time and reminder; whole-day leads keep the clock time across a daylight saving change.
- Pinegrap AI's daily digest: due once a day after its hour, mentions taken out, at most eight lines.
- File previews: fixed edges, thumb and frame addresses skip a GIF and an address that already asks for a width.

## What was left?
- Somebody reading a public channel they are not in closes a pin in the browser only (`ws-pin-closed:<channel>:<message>` in localStorage, `pinClosedHere()` in workspace.js): the same message pinned again stays closed there. A key with the pin's moment would need `pinned_at` in `ws_channel_pin_present()`.
