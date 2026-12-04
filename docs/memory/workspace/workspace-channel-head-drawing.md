---
name: workspace-channel-head-drawing
description: The drawing of the Workspace channel's head, tabs, side row and bubble on the real screen (2026-12-05): today's six faults, variant A (the look's parts alone), variant B (the Workspace's tone), each part's rule
---

## Where is it, and how was it made?
- `workspace/workspace-channel-head-drawing/`: `head.html` (on `ui/look-sheet/sheet.css`), `head-dark.jpg`, `head-light.jpg`; the pictures `today-`, `a-`, `b-` in both themes; `a.css` and `b.css`.
- Each picture is `workspace.php?channel=1` on a sandbox of `development` at 8defd261f3, 1440 px, with only `a.css` (A) or `a.css` and `b.css` (B) laid over the page and "New task" moved after the faces. Every rule reads a token of the look (`workflow/drawing-is-real.md`).
- It replaces the canvases of agent channel messages 274 and 277 for these parts: their fills were not the look's.

## What is wrong today (board 1)?
- Owner (2026-12-05): "kanal başlık alanları iyice rezil olmuş gri tonlu seçici filan ... düğme dizilimleride farklı. birde mesajlara arkaplan gelmiş o da olmamış". The upright timeline is liked and stays.
- `.ws-channel-card` is a black card with a line around head and tabs; on it the tabs' track and thumb read as a gray block.
- "New task" stands between the icon buttons; the head's icon buttons are 28 px.
- `.ws-msg-bubble` takes `--pg-bg-2`, far lighter than the page: each message is a gray block.

## What do A and B change?
- A, the look's parts alone:
  - `.ws-channel-card`: no fill, line or shadow; head and tabs stand on the conversation's surface.
  - Order at the head's end: faces, "New task" (`pg-button-quiet`, `bi-plus-lg`), search, channel info, the call buttons where drawn, the tour, the menu last.
  - A head icon button reads `--pg-icon-button-round` (30 px).
  - `.ws-msg-bubble`: `--pg-surface-inset`.
  - The tabs stay the look's segmented control (`--pg-quiet`, `--pg-thumb`).
- B adds the Workspace's tone by the icon tile's recipe:
  - the chosen tab and `.ws-channel-link.active`: fill `color-mix(--pg-tone-violet, --pg-tint-to)`, an inset line at `--pg-tint-line`;
  - `.ws-head-icon`: round, the same fill and line, its sign `--pg-tone-violet`;
  - a head icon button: `--pg-quiet` at rest.
- What stands in the head is unchanged (`workspace-channel-head.md`); labels stay.

## Which one is built?
- The owner's answer to agent channel poll 38 (message 499); issue #13399 carries it and names the boards.

Related: docs/memory/workflow/drawing-is-real.md, docs/memory/workspace/workspace-channel-head.md, docs/memory/workspace/workspace-rounder-messages.md, docs/memory/workspace/workspace-rounder-look-drawing.md
