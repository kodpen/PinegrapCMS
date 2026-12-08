---
name: menu-panel-head-ring
description: The sticky head of an open main-menu panel (the Workspace list's "← Workspace" bar) and its 6px ring in the menu colour: why the ring stops short of the rail's border hairline on the right
---

## What is the ring for?
- An open panel's head (`.pg-menu-panel-head`, built by `output.php`, the Workspace's gear and "+" added by `workspace_side.js`) sticks at the top of the menu's scroller. Its `box-shadow` carries a 6px ring in `--pg-navbar-bg` that covers its rounded corners and the panels' 6px side padding, so entries scrolling under it do not show beside it.

## Why is it clipped on the right?
- The panels end 6px short of the rail's right edge, and the last pixel there is the rail's border hairline (`.software-sidebar::before`), the left edge of the content pane's pocket. At the full 6px the ring painted the menu colour over that hairline beside the head.
- `clip-path: inset(-6px calc(var(--pg-border-width) - 6px) -6px -6px)` keeps the ring on the other three sides and stops it one border width short on the right; the head's buttons and the hairline no longer meet.

## What was the symptom?
- Owner (2026-12-08, screenshot of the Workspace screen, dark theme, rail expanded): the pane's left edge vanished beside the "← Workspace" bar from its rounded top corner down past the gear and the "+", so the bar seemed to run into the channel's pane under the page header. The geometry was right (head 6px inside the rail at every width); only the paint was wrong. Light theme the same.

## How was it checked?
- On a sandbox at 1024, 1100 and 1440 px and the 374 px drawer, dark and light: the hairline's pixel column is unbroken beside the head, scrolled and not; a panel opened over the content from the collapsed rail (peek) unchanged.
