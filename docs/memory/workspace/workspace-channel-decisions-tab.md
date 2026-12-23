---
name: workspace-channel-decisions-tab
description: The channel's Decisions tab draws each decision as a card of its own with a gap between them, not stacked like the conversation's messages
---

## How does the Decisions tab draw its list?
- `loadList('ws_channel_decisions')` (workspace.js) draws each message with `messageNode()` plus Show in the conversation; `.ws-pane-decisions` flows the cards in columns (#8759, `workspace-channel-panes.md`): each `.ws-msg` a card framed on four sides, its tag naming the kind; no coloured edge since the owner asked the green away (2026-11-11).
- In the conversation the same messages keep the rhythm of the ones around them.
- In an agent channel a This channel / All agent channels choice sits above the cards, and a card from another agent channel names it (`agent-channel-decisions.md`).

## Are all decisions reached?
- 300 at a time (`WS_DECISIONS_PAGE`): `ws_channel_decisions` takes `from` and answers `more` and `next` (`ws_channel_decisions_page()`), Show older decisions under the last card draws the next page. The export reads up to 5,000 (`ws_channel_decisions()`'s limit).

## Why?
- Owner (2026-10-31): the decisions stood stuck one under the other; "belli bir standartta düzen olsun", as in the drawn design (`workspace-channel-screen.md`).
