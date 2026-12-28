---
name: workspace-assistant-column
description: Plan (owner 2026-12-26): in the Workspace an assistant's row opens the Assistant column on the right, the talk in the centre goes, and the flow card opens the column too; AC1-AC2
priority: 7
---

## What is asked?
- Owner (2026-12-26, `workflow/decisions-made-product-388.md`): the assistants keep their names under the direct messages, the talk window there goes, and a click opens that assistant's panel from the right as "Ask the assistant"; in channels too.
- His finding behind it: over a channel the Flows card "Describe it to the assistant" closes the flow and goes to the talk in the centre, while on the Flows screen the same card opens the column. The talk in the centre is narrow, leaves a scrollbar mid-screen and lacks what the column can do.
- Today (`workspace/assistant-talk-workspace-screen.md`): `workspace.php` draws no column; the top bar's button is a link to the talk, a row of the list.

## How is the screen put together?
- The list's "Chats": each assistant's row stays as it is (picture, name, time, unread dot). A click opens the panel's Assistant column on that assistant (`pgAssistantPanel.open(from, false, key)`); the centre keeps what it showed. The row is marked while the column shows its talk.
- The column is drawn on `workspace.php` in every view, and the top bar's button there is the column's toggle, as on every panel screen.
- Width: docked from 1200 px by the column's own rule (`ui/assistant-panel.md`). While one of the Workspace's own right panels is open (a discussion, Channel info, a task) and the centre would fall under its least width, the column lies over the page; the worker measures that width at 1200, 1366 and 1440 px. Under 768 px it covers the screen as everywhere.
- Every road that drew the talk in the centre opens the column: `?assistant=<tag>`, a talk's channel id (`?channel=N`, the palette, a notice, a search hit under "Assistants"), "Ask the assistant" of a record's menu, a record dragged to the field, and the flow layer's card, which leaves the flow open (the column lives in a layer as in any modal window).
- The column's "Open in Workspace" link goes: no talk screen is left. A line sent from the Workspace still carries the place "Workspace".
- The centre's talk is removed, not kept beside the column. A channel's own assistant, which answers in the channel, is untouched: the column is the person's private talk.

## What if the column cannot stand beside a channel?
- Owner: then the click goes to Today (`workspace.php?view=home`) and the column opens there. The worker says which fault it met on the sandbox and asks the architect before building that way.

## Steps
The plan's holder marks lines `free`; a line without the word waits.

- AC1 (M) `free` The whole change on the Workspace screen: the column and its toggle on `workspace.php`, the rows and every road above, the layer's card, the width rule, the centre's talk and its code taken out, tests moved (`tests/workspace_assistant_talk_screen_test.php`). Sandbox: a channel with a discussion open, Today, a flow layer, a phone; "Screen check", speed last. The worker corrects `workspace/assistant-talk-workspace-screen.md` and `workspace/workspace-flow-ai-start.md`.
- AC2 (S) after AC1, by the architect: the lasting lines to `workspace/` and `ui/assistant-panel.md`, this plan deleted.

## Schema?
- None.
