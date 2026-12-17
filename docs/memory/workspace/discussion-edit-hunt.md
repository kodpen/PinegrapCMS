---
name: discussion-edit-hunt
description: Bug hunt of a discussion's "People in the discussion", "Edit discussion" and the people picker (DED1 #15616, DED2 #15645): the four faults fixed, what read clean
---

## What was fixed?
- Only a disabled or taken-out member of a private channel left outside a discussion: "Edit discussion" drew "Bring people in" with an empty picker. `discussionOutside()` (workspace.js) now counts people of the team only (`BOOT.people`), as the picker lists and `ws_channel_add_members()` takes.
- The discussion menu offered "Bring people in" to every poster in an open discussion; with everybody in, it opened the drawer without its people part. It now hangs on `editParts().people`.
- The people picker: a chip's cross pressed from the keyboard dropped the focus to the page body (the chips are drawn again on each turn). `chipOut()` hands it to the cross in its place, the one before it, or the search.
- People brought into a discussion got "{name} added {people}", Turkish "kanala ekledi" (to the channel). `ws_channel_added_line()` (channels.php, pure) writes "{name} brought {people} into the discussion" there; a channel keeps its line.
- Tests: `tests/workspace_discussion_edit_test.php`, `workspace_people_picker_test.php`, `workspace_channel_join_leave_lines_test.php`.

## What read clean?
- Server: `ws_thread_rename_check()` and `ws_channel_members_add` need a poster (member, parent readable, not archived); a concluded discussion is archived, so neither writes there. `ws_channel_add_members()` takes only people of the team who read the parent channel, whatever list the browser sent.
- Agents' part: drawn from the server's `agents_can_edit`; the module's own checks unchanged.
- Rename: 80 characters as `WS_THREAD_TITLE_MAX`; a failed save re-enables Save and shows the error; a failed bring-in keeps the drawer, the choice and the count.
- Every string through `lang()`; light and dark, 1,440 and 390 px; the longest name is cut with an ellipsis in its row.

## What was left?
- A bring-in the server takes only in part (a reader lost the parent channel meanwhile) closes the drawer without saying who was left out; with the list above it needs a race.
