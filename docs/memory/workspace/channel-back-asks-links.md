---
name: channel-back-asks-links
description: "Bring back from the archive" asks about guest and share links (#19012): the window and its tick, who may keep them, keep_links and the dry run of the API, what is not asked
---

## What happens to a channel's links when it comes back from the archive?
- A guest whose share is not ended and whose link has not expired, and a share link of an item or the board that would answer again, are asked about: the window names each, with "End their links" ticked. Nothing of the kind: the channel comes back at once.
- Ticked, they are ended while the channel is still archived, then it opens; its lines: "brought this channel back", then the usual line of each ended share. Unticked, the same addresses work again.
- A guest's own room is asked about too; its guest is ended as "ended the conversation with" and the room stays open for a new link.
- Owner (2026-12-23, agent channel poll): the window, its tick on by default, the same default at every door without a window.

## Who may keep them?
- Who may share the channel with a guest (`ws_channel_can_share()` asked of the channel as open; in a guest's room the staff in it). Anybody else who may bring it back sees no tick: the window says the links are ended. The server decides (`ws_channel_back_kept()`): a "keep" from somebody who may not ends them.

## What do the API and MCP do?
- `workspace.channels.update` with `archived` false ends them unless `keep_links` is true (default false). A dry run's detail names them: `ended_guests` and `ended_links` (id, kind, name), or `kept_guests` and `kept_links`.
- No assistant's change card brings a channel back (`changes.php` has no such kind).

## Where is it?
- `includes/workspace/channel_back.php`: `ws_channel_back()` (what would work again), `_ask()` (the window), `_rehearsal()` (dry run), `_end()`, `_ended_lines()`. `ws_channel_archive($viewer, $channel, $archive, $links)`: `end` (default), `keep`, or `ask`, which writes nothing while there is something to ask.
- The panel's `ws_channel_archive` action without `links` is `ask`; the window is `assets/js/workspace_channel_back.js` (`PGWsChannelBack.bring()`), 20 names a part, then "+n more"; the tick stays in sight under a long list.
- One guest is ended by `ws_guest_way_in_close()` (share, sessions, links), shared with "End the share" and a room's end.

## What is not asked about?
- An approval link sent outside the team, still pending: it opens again with the channel (`approval-guest-frozen-channel.md`).
- Several channels at once: the panel has no bulk bring-back; a window for one would group the list by channel, one tick for all.

Tests: `tests/workspace_channel_back_test.php`.
