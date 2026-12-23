---
name: archived-channel-screen
description: What an archived Workspace channel's screen offers: no New task in the head, the Tasks tab or the Board tab, and the strip about its guests says their links do not open (#18905)
---

## Where is "New task" offered?
- In a channel's head (`drawCenter()`), its Tasks tab (`drawTasks()`) and the Board tab's toolbar (`ws-cb-new`), only where the reader may write (`channel.can_post`, `ws_can_post_channel()`). An archived channel, a room that is only read and an earlier version of the conversation have none.
- Symptom before #18905: the form opened there and its save was refused with "You cannot post in that channel." (`ws_task_validate()`).
- A new button that opens such a form asks `can_post` too; the plus of a Board column already did (`data.can_post`).

## What does the strip about the guests say?
- An archived channel opens for no guest (`ws_guest_refusal()`), though their links are kept and open again when it is brought back. So `shareBar()` draws the row in a quiet tone with "This channel is archived. It is shared outside the team with …, but their links do not open while it is archived.", and nobody as "Here now".
- The row is not left out: its "Manage" is the only way to end a share there, as "Share with a link" leaves the menu of an archived channel (`ws_channel_can_share()`).

## Tests
- `tests/workspace_share_notice_test.php`.

Related: docs/memory/workspace/workspace-channel-head.md, docs/memory/workspace/workspace-channel-board-rules-archived.md, docs/memory/workspace/share-links-channel-sharing.md
