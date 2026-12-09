---
name: workspace-file-overview
description: Start file of the workspace-file-* cluster: files in a Workspace channel (the address gate, the file card, files sent together as a group, files from the file manager) and which file holds each part
---

## What is it?
- A file sent into a Workspace channel or note: who may open it by its address, how its card and the Files tab show it, files sent together drawn as one message, and files of the file manager posted into a channel as a copy.

## Which file holds what?
- Who `get_file.php` serves a channel's or note's file to: `workspace-file-address-gate.md`.
- The file card, Preview and Download, Save as data into a Data table: `workspace-file-card-preview.md`.
- Files sent together as one group (the column, joining, reading, counting, deleting, forwarding, pinning): `workspace-file-groups.md`.
- The group's bounds and what was left out: `workspace-file-groups-limits.md`.
- The group's screen (upload card, grid, tile menu, Quick Look, pin bar): `workspace-file-groups-screen.md`.
- Deleting a head or a member, forward and pin of a group: `workspace-file-groups-delete.md`.
- Groups in the API, MCP, webhooks and agents: `workspace-file-groups-agents.md`.
- The guest page reading a group its newest lines cut: `workspace-file-groups-guest.md`.
- A file manager file posted into a channel: `workspace-file-manager-files.md`.
- A video's frame, play mark and length on the card, a group's tile and the Files tab: `workspace-file-video-frame.md`.

## What binds every part?
- A page of messages is made whole by `ws_file_group_whole()` (`includes/fn/ws_file_groups.php`): a group the page's edge cut is read by its key, and the rows between its files come too. A reader with fewer lines (the guest page) passes its columns and filter, so the rows added are ones it may read.
