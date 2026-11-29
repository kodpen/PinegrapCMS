---
name: bug-hunt-areas-channel-file-groups
description: Bug hunt of files sent together in a channel (area 9, 2026-11-29, PR #12370): six faults fixed, one issue opened for the guest page, what read clean
---

## What was the area?
- `channel-file-groups` of the areas of the night of 2026-11-29 (#12359), FG1 to FG5: `includes/fn/ws_file_groups.php`, `includes/workspace/pins.php`, `files.php`, the group parts of `actions.php` and `messages.php`; `eras.php` and the file route of `api_resources.php` where a group fault reached them.

## What did it fix? (#12370)
- Load older lost the messages written between a cut group's files: the head added to the page became the oldest row the next page is read before. `ws_file_group_gaps()` now reads them too (`workspace/workspace-file-groups.md`).
- In a discussion following an agent, each later file of a send asked the agent again and dropped the head's request: the agent answered the last file without the words or the others. A member without words asks nobody.
- "Delete this file" sent twice on a head (a second click, another screen) deleted the whole message, its words and every other file. Now a file already gone takes nothing (`workspace/workspace-file-groups-delete.md`).
- Delete for me on a head left its files standing alone in the reader's conversation; they are hidden with it.
- An earlier version of a conversation (`eras.php`) drew a cut group in pieces; it is read whole.
- The pin bar read an empty line for a head that gave up its file with one file left; it names that file.

## Which issue did it open?
- #12375: the guest page draws a cut group's files one by one (`ws_guest_messages()` reads no group whole).

## What read clean?
- `ws_file_group_check()` and `ws_file_group_head()`: channel, sender, age, size, a recording, a member named as head.
- The member's insert and head mark, the refused file posted alone, the hold and release of the head's requests, `ws_file_group_done` by the head's writer only.
- Unread counts by head, jump to a member landing on its head, pinning a member, forward taking the whole group, the brief's file lines.
- Left as known: a reply's quote of a grouped head (`workspace-file-groups-limits.md`); the pin thumb of an edited canvas picture shows the first version's copy (cosmetic).

Related: docs/memory/workflow/bug-hunt.md
