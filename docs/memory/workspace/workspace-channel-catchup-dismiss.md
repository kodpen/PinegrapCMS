---
name: workspace-channel-catchup-dismiss
description: The channel's catch-up line goes once Go was used, steps through several mentions, comes back with a newer message, and stands in the tabs row on a wide screen (#14196)
---
## When does the catch-up line go away?
- Go to where you were mentioned goes to the first unread mention left; with more waiting, the count goes down by one and the button leads to the next; after the last one the line goes. Go to new messages goes to the "New" line and takes the line away. Overdue tasks and Sum up what I missed keep it.
- Close and a used Go are remembered by the newest message the line stood for (`ws-catchup-seen:<channel>` in localStorage, `{upto, day}`), not by the day: a later message or mention brings the line back, counting only the mentions newer than the mark. A line of late tasks alone is closed for the day (`day`).
- `catchupShown()` and `catchupSeenAfterGo()` (pure, workspace.js) decide it from `newest`, `mentions` (every unread mention id), `unread` and `mention_part` that `ws_channel_catchup()` sends; `test_workspace_channel_catchup_goes_away_once_used_and_comes_back_with_news` runs them under node.
- Before, the line stayed after Go with the same count and button, and a closed line stayed closed for the day (`ws-brief-closed:<channel>:<date>`, now unread), so a later mention that day was not announced.

## Where does the line stand on a wide screen?
- From 768 px, `placeCatchup()` (workspace.js) moves it into the tabs row, right of the tabs (`.ws-channel-card > .ws-catchup`, grid column 2, `justify-self: end`), as wide as its words and buttons, when its text fits there unclipped; otherwise, and again on every resize, it goes back to the strip over the conversation. Under 768 px nothing changed.
- The summary of Sum up what I missed opens under it in the same column; the tabs and the line then keep to the row's top. The pinned message and the open items line stay in the strip.
- Before, it took a full row for a few words while the tabs row stood empty to the right.

## Why?
- Owner (2026-12-06, agent channel messages 965 and 967, with two screenshots): the line stayed after its button was used, so a later mention went unnoticed, and it took a full row on a wide screen. The behaviour is the architect's reading in issue #14196.

Related: docs/memory/workspace/workspace-channel-catchup.md, docs/memory/workspace/workspace-channel-new-line.md
