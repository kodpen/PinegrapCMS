---
name: workspace-channel-timeline-rail
description: The conversation timeline's upright rail from 992 px (RL5, board R3): days upright, the window that scrolls the conversation, the unread and new-reply counts, wheel and keys, the card at its left
---

## Why upright?
- Owner (2026-12-04, `workflow/decisions-made-workspace-54.md`, canvas in agent channel message 282): on a wide screen the timeline stands at the conversation's right edge in the scrollbar's place. Board R3 of `workspace-rounder-look-drawing-2.md`, step RL5 of the rounder look.

## Where does it stand?
- From 992 px: the rail (`mount(…, 'rail', …)`, `.ws-ctl.ws-ctl-rail`), 28 px wide, round, in `.ws-pane-row` beside the messages pane, only on the Messages tab. The pane draws no scrollbar there; the jump to the newest message (`.ws-jump-end`) steps 28 px left (`.ws-center.ws-has-rail`). A discussion pane stands to the rail's right.
- Under 992 px the rail is `display: none`; measured at no width, the script marks `.ws-app.ws-ctl-narrow` and the timeline stands at the foot of Channel info, the well below. On the other tabs `drawCenter()` sets that class itself, so Channel info holds it there at every width.
- The layout is one along either axis: `setAlong()` writes a turn's `left`/`width` as `top`/`height` on the rail.

## How is the rail drawn?
- Top to bottom, oldest first. A day's name stands upright (`writing-mode: vertical-rl`) at its start, the bars beside it; a day's hairline runs across. The zoom buttons are two round icon buttons at its foot. A cut end fades over 22 px.
- The part on the screen is a round window across the rail (`.ws-ctl-here`): dragging it scrolls the conversation to the message at its top (`hooks.reach()`, `timelineReach()` in workspace.js, loaded messages only); a click elsewhere opens the message.
- Counts (`hooks.marks()`, `timelineMarks()`): a round accent badge where the "New" line stands, with its count (`newLineAt()`), and an amber one on each message whose open discussion has replies not yet read (`thread.unread`).
- The wheel on the rail moves along it while it is longer than the rail; a wheel it does not take scrolls the conversation. Up and Down step a message the rail's way (Down is newer). The card stands to the rail's left, level with the message, two lines of the text.
- The card adds chips from `hooks.chips()` (`timelineChips()`): "Discussion" and its replies for a loaded message with a discussion. Its corners are `--pg-radius-menu`.

## What is left of the tabs-row strip?
- The rules on `.ws-channel-card > .ws-ctl` (the old holder, and the phone keyboard's) draw nothing now; RL7's close-out deletes them after RL2 (#13329), which edits the same lines.

## How was it checked?
- On a sandbox at 1440, 900 and 375 px, light and dark (screen check in the RL5 PR). `test_workspace_conversation_timeline_rail` in `tests/workspace_conversation_timeline_test.php` pins the rules.

Related: docs/memory/workspace/workspace-channel-timeline.md, docs/memory/workspace/workspace-channel-timeline-zoom.md, docs/memory/workspace/workspace-channel-timeline-card.md
