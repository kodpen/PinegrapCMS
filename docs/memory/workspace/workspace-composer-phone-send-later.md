---
name: workspace-composer-phone-send-later
description: Send stands alone at every width and the Send later clock is a plain round tool just before "Aa"; under 576 px with "Aa" off it is a line of the "+" sheet (#15409, Send alone at every width)
---

## Where is Send later?
- At every width the clock (`.ws-send-later`) is a plain round tool of the row, unfilled like the paperclip (`pg-icon-button pg-icon-button-sm`), just before "Aa": `composer()` pushes it after "/" and before the marks, and the toolbar puts "Aa" before the first group of marks. It never stands beside Send or in one pill with it.
- Under 576 px with "Aa" off the clock waits with the other tools; Send later is a worded line of the "+" sheet (`toolsSheet()`): icon `bi-clock`, text `sm_send_later`, after "Slash commands", before "Format".
- It is drawn only with `CFG.scheduled_messages`, not in a direct message, not in an era box (`later` stays `null`, so the sheet line drops).

## How wide is Send?
- `.ws-send` is the filled button, the row's height, alone at the row's end: `flex: 1 0` one circle, `max-width` 1.75 circles, the place the Send and clock pill held. Never narrower than a circle; it widens where the row has room.
- From 576 px and in the discussion panel: 53 px wide, 30 px high.
- Under 576 px, "Aa" off: alone in the one-row grid, the size of "+" (40 px circle).
- Under 576 px, "Aa" on (touch phone): one line; Send 53 px at 375 and 414 px, 33 px at 320 px.
- The discussion panel at 320 px: the eight tools take 240 of the row's 267 px, so Send takes a line of its own, at the row's end (`margin-left: auto`); the pill wrapped there as well.

## What does the clock do?
- One handler: a waiting file gives the `sm_no_files` toast; an empty box or a message being edited puts the cursor in the field; otherwise the times menu (the presets and "Custom…") opens by the clock, or by "+" when the sheet's line clicked the hidden clock (`shownTool(later)`).

## What stays as it was?
- The clock's menu, its name (title, aria-label), the "+" sheet's line, `voiceSwap()` trading the microphone with `self.sendNode` (now Send itself), and nothing stored changes.

## Why?
- A thumb aiming at Send landed on the clock flush against it, and the times menu opened instead of the message going out (#15409 under 576 px).
- Owner (2026-12-19): Send was still too small, most of all on a phone; a tester pressed Send later when she meant to send. The architect laid out Send alone at every width and the clock as a tool before "Aa".
- Owner (2026-12-13): under 576 px Send later does not stand beside Send (`workflow/decisions-made-workspace-71.md`).

## Where is it tested?
- `tests/workspace_composer_round_test.php` (`…_clock_is_a_plain_tool`, `…_sheet_has_send_later`, `…_send_is_the_round_filled_button`); `tests/workspace_look_regressions_test.php` (`…_send_stands_alone`).

Related: docs/memory/workspace/workspace-channel-composer.md, docs/memory/workflow/decisions-made-workspace-71.md
