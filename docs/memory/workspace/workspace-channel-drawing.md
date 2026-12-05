---
name: workspace-channel-drawing
description: Drawing of the Workspace channel on the real screen (2026-12-05): head, channel colour in three tones, no bubble, catch-up pill, tick box, plain upright rail; wide and phone
---

## Where is it, and how was it made?
- `workspace/workspace-channel-drawing/`: `channel.html` (on `ui/look-sheet/sheet.css` and `boards.css`), `channel-dark.jpg`, `channel-light.jpg`; the pictures `today-` and `new-` (wide, phone), `plain-wide-`, `sel-today-`, `sel-new-` in both themes; the rules `head.css`, `msg.css`, `catchup.css`, `up.css`.
- Each picture is `workspace.php?channel=1` on a sandbox of `development` at 8defd261f3, 1920 px and 390 px, the channel's colour Teal. Laid over the page: the four stylesheets, "New task" moved after the faces with `bi-plus-lg`, `pg-round` on `.ws-catchup`, its close as `pg-icon-button` with `bi-x-lg`. Every rule reads a token of the look (`workflow/drawing-is-real.md`).
- Why 1920 px: a message box stops at 90rem and is tinted from 1700 px (`workspace-message-box-width.md`); narrower, neither shows, and the owner read a 1720 px picture as the boxes stretched again.

## Which boards?
- 1 Today. 2 The new screen. 3 No colour chosen. 4 Choosing messages. 5 The timeline's switch and 6 a conversation whole on the screen: `workspace-channel-drawing-rail.md`. 7 Each part and its rule: the table a step builds from.

## What changes (board 2)?
- Head: `.ws-channel-card` has no fill, line, shadow or colour wash. Order at its end: faces, "New task" (`pg-button-quiet`, `bi-plus-lg`), search, channel info, the call buttons where drawn, the tour, the menu. A head icon button: `--pg-icon-button-round`, `--pg-quiet` at rest.
- The channel's colour (`--ws-ch`) in three tones and nowhere else: the head's round tile `--pg-tint-from`, its sign mixed 75 % toward `--pg-fg-emphasis`; the chosen tab `--pg-tint-to` with an inset line at `--pg-tint-line`; the chosen side row `--pg-tint-select`, no line. With no colour chosen all three stay gray (board 3). The Workspace's violet is on none of them.
- Messages: `.ws-msg-bubble` has no fill, padding or shape in the conversation; its code chip takes `--pg-bg-2`. The box keeps its width, gap and sender tint.
- Choosing messages: `.ws-pane-selecting .ws-msg.ws-msg-choosable` keeps `padding-left: 2rem`, so the tick box stands left of the avatar. Today a later `.ws-msg` padding wins and it stands under the avatar.
- The catch-up line: a quiet pill in the rounder scope (`--pg-quiet`, `--pg-radius-round`; `--pg-radius-card` with a summary open), a gray clock, no violet. It never scrolls; only `.ws-catchup-recap` does (40vh).
- The catch-up line under 768 px: its action and Close are the look's icon buttons, no minimum size, no negative margin. Today Close, 44.8 px in a 40 px line, makes it scroll.
- The timeline rail: 34 px, no fill or line; bars 8 px in its middle, round at a run's two ends; a day's name flat in the gap between days; the part on the screen `--pg-quiet` with an inset accent line; the zoom buttons with no hairline.
- Under 992 px the rail, once shown, stands at the conversation's right edge: 20 px, bars 6 px, a day as its hairline, no name, no zoom buttons; the pane draws no scrollbar. Channel info holds the timeline on the other tabs only.
- The phone's way back to the channel list (`.ws-channels-toggle`): the look's quiet pill, text `--pg-fg-body`.

## What stays?
- What stands in the head and every label (`workspace-channel-head.md`); the rail's zoom, wheel, keyboard and card rules (`workspace-channel-timeline.md`); the catch-up line's content and actions (`workspace-channel-catchup.md`).

## Who decided, and where is it built?
- Owner (2026-12-05): `workflow/decisions-made-workspace-57.md`, `-59.md`.
- Issue #13399 builds it in one PR. Not built yet.

Related: docs/memory/workspace/workspace-channel-drawing-rail.md, docs/memory/workflow/drawing-is-real.md, docs/memory/workflow/decisions-made-workspace-57.md, docs/memory/workspace/workspace-message-box-width.md, docs/memory/workspace/workspace-channel-timeline.md
