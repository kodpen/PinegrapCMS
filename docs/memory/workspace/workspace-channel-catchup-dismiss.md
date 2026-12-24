---
name: workspace-channel-catchup-dismiss
description: The channel's catch-up line goes once Go was used, steps through several mentions and comes back with a newer message (#14196); shown as the channel bar's catch-up chip
---
## When does the catch-up line go away?
- Go to where you were mentioned goes to the first unread mention left; with more waiting, the count goes down by one and the button leads to the next; after the last one the line goes. Go to new messages goes to the "New" line and takes the line away. Overdue tasks and Sum up what I missed keep it.
- Done (Close before the channel bar, `workspace-channel-bar.md`) and a used Go are remembered by the newest message the line stood for (`ws-catchup-seen:<channel>` in localStorage, `{upto, day}`), not by the day: a later message or mention brings the line back, counting only the mentions newer than the mark. A line of late tasks alone is closed for the day (`day`).
- The news pill reads the same line; its Close writes no mark, so the chip stays (`workspace-channel-news-pill.md`).
- `catchupShown()` and `catchupSeenAfterGo()` (pure, workspace.js) decide it from `newest`, `mentions` (every unread mention id), `unread` and `mention_part` that `ws_channel_catchup()` sends; `test_workspace_channel_catchup_goes_away_once_used_and_comes_back_with_news` runs them under node.
- Before, the line stayed after Go with the same count and button, and a closed line stayed closed for the day (`ws-brief-closed:<channel>:<date>`, now unread), so a later mention that day was not announced.

## Why?
- Owner (2026-12-06, agent channel messages 965 and 967, with two screenshots): the line stayed after its button was used, so a later mention went unnoticed, and it took a full row on a wide screen. The behaviour is the architect's reading in issue #14196.

Related: docs/memory/workspace/workspace-channel-catchup.md, docs/memory/workspace/workspace-channel-new-line.md
