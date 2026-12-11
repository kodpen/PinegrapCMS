---
name: workspace-channel-drawing-rail
description: Boards 5 and 6 of the Workspace channel drawing (2026-12-05): the timeline's switch, shown wide and hidden on a phone at first, and a conversation whole on the screen filling the rail with no window
---

## Where is it?
- Boards 5 and 6 of `workspace/workspace-channel-drawing/channel.html` (removed once built; in git at `592ad1f18a`) (`workspace-channel-drawing.md` holds boards 1 to 4); the pictures `tl-open-`, `tl-closed-` (wide, phone) and `fit-before-wide-`, `fit-after-wide-` in both themes; the rules `toggle.css`, `fit.css`.

## What is the timeline's switch (board 5)?
- A small icon button (`pg-icon-button pg-icon-button-sm`, `bi-distribute-vertical`, class `ws-ctl-toggle`, `aria-pressed`) shows or hides the rail. Titles: "Hide the timeline", "Show the timeline".
- Shown: the third button at the rail's foot, under the two zoom buttons, pressed (the icon button's own pressed fill and line).
- Hidden (`.ws-center.ws-rail-off`): the rail is not drawn and its width goes back to the messages; the pane draws the browser's thin scrollbar (`scrollbar-width: thin`). The switch stands alone at the conversation's bottom right corner above the writing box (in `.ws-composer-wrap`, `right: 1.25rem`, `bottom: calc(100% + .5rem)`, round, `--pg-quiet`); the jump to the newest message steps left of it.
- Under 992 px the switch is finger-size (`--pg-icon-button-touch`) and stands at that corner in both states, `right: .25rem`; a shown rail ends above it.

## How does the rail come the first time, and where is the choice kept?
- With no choice kept: shown from 992 px, hidden under it.
- The choice is the person's, kept in the browser (`localStorage`, as the list density is) for every channel: no setting, no schema.

## What does a conversation that is whole on the screen draw (board 6)?
- While the messages pane has nothing to scroll, the rail is `.is-whole`: its strip is laid out at the zoom at which it runs from the rail's top to its buttons, above the top zoom of 48 where it must; the window (`.ws-ctl-here`) is not drawn; both zoom buttons are disabled.
- A click on a bar still opens its message and the pointer still shows the card.
- It ends as soon as the conversation is longer than the screen (a new message, a smaller window, older messages loaded): the kept zoom or 5.2 at the newest end again, with the window. The state neither reads nor writes the kept zoom (`pg_ws_ctl_scale_<channel id>`). The same on a phone with the rail shown.
- Today (the board's first picture): seven messages take 87 px at the rail's top at zoom 5.2 and the window covers them all.

## How were the pictures made?
- On the sandbox of `workspace-channel-drawing.md`, with its stylesheets and these two. A script put the button in its place and set the classes, as no build draws them yet.
- Board 6 is a channel of seven messages over two days. The strip was drawn by the product at its top zoom and its places stretched by a script to the rail's height: the top zoom of 48 stops 55 px short.
- The browser that took the pictures draws no scrollbar, so the hidden state shows none; the board's mark says so.

## Who decided, and where is it built?
- Owner (2026-12-05): `workflow/decisions-made-workspace-59.md`.
- Built by #13438 (issue #13399) with the rest of the channel screen: `railSwitch()` in workspace.js, `timelineFitScale()` and the `is-whole` state in workspace_conversation_timeline.js (`workspace-channel-timeline-rail.md`).

Related: docs/memory/workspace/workspace-channel-drawing.md, docs/memory/workflow/decisions-made-workspace-59.md, docs/memory/workspace/workspace-channel-timeline-rail.md, docs/memory/workspace/workspace-channel-timeline-zoom.md
