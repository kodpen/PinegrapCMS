---
name: workspace-channel-news-pill
description: The news pill over a channel's conversation (CT2): what came while the reader was away, when it is drawn, when it steps aside, what Go, Sum up and Close do
---

## What is the news pill?
- When a channel opens with a catch-up, a round pill floats at the top centre of its conversation (CT2, #19874): "N new messages", "· <name> mentioned you" (the writer of the first mention waiting; "you were mentioned" when that message is not loaded), "Sum up what I missed" and Close. In a conversation narrower than 576 px: "N new", "@", "Summarize".
- `newsPill()` and `newsPlace()` (pure), `newsHolder()`, `drawNews()`, `newsWords()`, `newsNode()`, `dropNews()` in `workspace.js`; `.ws-news-*`. The holder `.ws-news` has no height, so no message moves for the pill.

## What does a press do?
- Its words: `catchupGo()`, the panel's Go too (`workspace-channel-catchup-dismiss.md`). Sum up starts the summary (`askRecap()`) and opens the panel at its part; with no AI connected there is no such button.
- Close takes the pill alone: the chip keeps its count until Go or Done.

## When is there none?
- Late tasks alone; an earlier version; the other tabs; a direct message, an assistant's talk, a discussion; the keyboard up (`body.ws-keyboard`).
- Once Go or Close was used or the "New" line was read (`lookNewLine()`, shared with the timeline's badge), for the rest of the visit (`newsGone`, reset where the read mark of a visit is taken). So when every new message is on the screen at the opening there is only the chip.

## What does it do where something else stands?
- `newsPlace()`: scrolled less than 52 px the first lines and "Earlier messages" are there, and it steps aside; when the conversation is shorter than its pane it stands under the last line instead. A channel of agents is such a one: its application lines are folded, 300 of them take three rows.
- It steps aside too under the open panel, where a call's window covers its place (a phone: the window stands at the top) and on a pane under 200 px (120 before the stack of agent questions took height under the conversation: opened by hand in a low window it leaves 160). The day chip is a line of the conversation and scrolls under it; the jump to the newest message and the Workspace's toasts stand at the bottom, the panel's own toast over the head.

## What was met?
- On a phone the row gets 3 px lower when its last chip leaves. That grown pane took the conversation back to its end and stopped the jump of Go just begun: `catchupGo()` jumps 60 ms later, once the row stands.
- The opening is said once to a screen reader (`barSaid`): the pill's words, or the chip's sentence where no pill is drawn.

## How is it tested?
- `tests/workspace_channel_catchup_test.php` (node). On Design examples it stands in "Channel bar".

Related: docs/memory/workspace/workspace-channel-bar.md, docs/memory/workspace/workspace-channel-new-line.md, docs/memory/workspace/workspace-channel-catchup.md
