---
name: workspace-file-groups-guest
description: How the guest page reads a file group the newest 80 lines cut: whole, under the guest page's own filter (#12375)
module: ws_file_groups
---

## How does the guest page read a group its 80 lines cut?
- `ws_guest_messages()` reads the room's newest 80 lines (or 80 before a line, `workspace-guest-earlier-lines.md`), then passes them through `ws_file_group_whole()` with its own columns and filter (not deleted, the room's kinds, people's and the room's agents' lines, after the clear's floor).
- `ws_file_group_rows_sql()` (pure) builds that query: `file_group IN (heads)` plus the caller's condition, oldest first; empty when no group is on the page.
- A group whose first files are older than the 80 lines is so drawn as one message with its grid, as on the staff's screen.

## What did it fix?
- Before #12375 the page read no cut group: `groupHead()` in `workspace_guest.js` found no head, so the group's newer files were drawn one by one and the grid never.
