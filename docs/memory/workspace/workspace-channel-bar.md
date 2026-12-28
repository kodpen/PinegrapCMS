---
name: workspace-channel-bar
description: The channel bar: tabs left, chips right (Shared outside, catch-up, pin, Waiting for you), one panel behind them; which chips, the phone's three, where each old row's action is
---

## What stands under a channel's head?
- One row (CT1, #19687): the tabs and, at the right, a chip for each thing the channel has to say; a quiet channel shows the tabs alone. The share row, the catch-up line, the pinned line and the open items line are gone. Audit or join, guest and era bars stay rows; news floats over the conversation (`workspace-channel-news-pill.md`). 43 px from the tabs to the messages, whatever is said.
- `barHolder()`, `barFacts()`, `drawBar()`, `fitBar()`, `drawBarPanel()` in `workspace.js`; classes `.ws-chbar-*` (`.ws-bar-*` is the list screens' bar, `workspace-screen-bar.md`).

## Which chips?
- `barChips(state)` (pure): Shared outside (amber, on every tab, an earlier version too), catch-up (count, "new", "@" when mentioned; late tasks alone their count), pin, Waiting for you (amber with "wait for you" and the count of what is asked of the reader by name (never a poll or a check-in) while there is one, else quiet with the count of all; tooltip and panel name both figures where they differ; architect, 2026-12-24). The last three on Messages only, never over an earlier version.
- Waiting for you leaves out the agent questions asked of the reader (`openItemsBesideStack()`): they stand in the stack (`agent-question-stack-cards.md`).
- The row's own width decides (`ResizeObserver`), so Channel info and a discussion count. Words leave while the tabs do not fit: "new", "wait for you", "Shared outside" last and only under 576 px. Then the tabs scroll under a fading edge. Under 576 px three chips: with four the pin's is left out, not its part.

## What does the panel hold?
- The pressed chip's part first, then catch-up, Waiting for you, pin, Shared outside. From 768 px a popover inside the card (`.ws-chbar-panel`), under it a sheet (`.ws-chbar-sheet`, a `drawer-bottom`).
- Late tasks alone take the title "Overdue tasks". Catch-up: Sum up what I missed, Go, Overdue tasks, Done (the old Close). Open items: Go on each. Pin: Go to the message, its read receipt or asking for one, Hide for me (the old Close). Shared: who, who is here now, Manage for who may.
- It closes on Escape, a press outside, the same chip, Tab past its end and before every jump. The focus goes back to the chip; when that chip left, to the first one, else to the chosen tab.

## What does a look change?
- `drawBar()` redraws a chip or the panel's parts only when their signature changed, in place, and keeps scroll and focus. `drawCenter()` drops the panel with the screen.

## What was met?
- On a phone the focus moving off a used chip ran `bindFit()`, which held the conversation at its end and stopped the jump. It now asks `self.atEnd`, which `leaveEnd()` clears.
- `body.workspace :focus:not(:focus-visible)` takes every shadow off what a pointer focused: the panel's float shadow and a chip's ring are given again by a stronger rule.
- The server sends no count of late tasks: `catchupCount()` reads it from the line's words.

## How is it tested?
- `tests/workspace_channel_bar_test.php` (node), `workspace_share_notice_test.php`, `workspace_channel_catchup_test.php`. "Channel bar" on Design examples: `pg_look_examples_channel_bar_pattern()`.

Related: docs/memory/workspace/workspace-channel-overview.md, docs/memory/workspace/workspace-channel-catchup.md, docs/memory/workspace/channel-open-items-line.md, docs/memory/workflow/decisions-made-workspace-94.md
