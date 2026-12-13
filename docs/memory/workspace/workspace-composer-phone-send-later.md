---
name: workspace-composer-phone-send-later
description: Under 576 px the channel's Send stands alone and Send later is a line of the "+" sheet; with "Aa" on the clock is a round tool apart from Send; from 576 px the pill stays (#15409)
---

## Where is Send later on a phone?
- Under 576 px, in the one-row box, Send stands alone at the row's end: the round filled button the size of "+" (`--pg-icon-button-touch`), every corner round. The clock (`.ws-send-later`) is still drawn in `.ws-send-group` but hidden by the stylesheet.
- Send later is a worded line of the "+" sheet (`toolsSheet()`, workspace.js): icon `bi-clock`, text `sm_send_later`, after "Slash commands", before "Format".
- The line shows only where the clock is drawn: `CFG.scheduled_messages`, not a direct message, not an era box (`later` is undefined otherwise, so the line has no node and drops).

## What does the line do?
- It clicks the hidden clock once the sheet has closed, so the clock's one handler runs; the times menu is written once.
- A waiting file: the `sm_no_files` toast. An empty box or a message being edited: the cursor goes into the field. Otherwise the times menu (the presets and "Custom…") opens by "+" (`shownTool(later)`), as every tool's menu from the sheet does.

## What with "Aa" on?
- `.ws-composer.is-expanded` hides "+" and shows every tool in the row: the clock is a round tool of its own (`width: var(--pg-icon-button-size-sm)`, no split hairline), the row's gap between it and Send (`gap: inherit` on `.ws-send-group`).

## What stays as it was?
- From 576 px, the 576-768 px layout and the narrow discussion panel: Send and the clock are one pill (`.pg-button-split`).
- `voiceSwap()` still trades the microphone with `self.sendNode` (the group): under 576 px only Send shows in it, so the microphone takes the same cell while the box is empty.
- Nothing stored changes; a scheduled message is made, listed and sent as before.

## Why?
- A thumb aiming at Send landed on the clock, three quarters of Send's width and flush against it, and the times menu opened instead of the message going out.
- Owner (2026-12-13): under 576 px Send later does not stand beside Send (`workflow/decisions-made-workspace-71.md`). Issue #15409.

## Where is it tested?
- `tests/workspace_composer_round_test.php` (`…_phone_send_stands_alone`, `…_sheet_has_send_later`).

Related: docs/memory/workspace/workspace-channel-composer.md, docs/memory/workflow/decisions-made-workspace-71.md
