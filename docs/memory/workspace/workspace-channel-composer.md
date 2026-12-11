---
name: workspace-channel-composer
description: The channel's writing box in the rounder look (RL4): round tools and Send; under 576 px "+", the pill field and Send, the tools in a bottom sheet; Aa, the paperclip, the keyboard rules
---

## What is the row on a wide screen?
- `composer()` (workspace.js): the box `.ws-composer.pg-round` (corners `--pg-radius-card`), the field on top, then one row of attach, @, #, emoji, insert, /, Aa (and Pinegrap AI's rewrite), an empty `.ws-composer-hint` that grows, the count, Send (with the scheduled-send clock) or the microphone (RL4, R2 line 7).
- From 576 px the row's icon buttons are 30 px circles (`--pg-icon-button-size-sm` set to `--pg-icon-button-round`). Send (`.ws-send`) is the round filled button, its word only its `title`/`aria-label`; with Send later the pair is one pill (`.pg-button-split`).
- The hint span stays empty; the expanded box writes its "Ctrl+Enter to send" there (`workspace_editor.js` `expanded()`). Bold, italic, lists and undo (`.ws-composer-format`) show only in the expanded box ("Aa"); the bar over a selection still formats everywhere.

## What do the paperclip and Insert hold?
- The paperclip holds files only: "From this device", "From the file manager"; without the file manager (`CFG.library`) a click picks a file. Owner (2026-12-04, `workflow/decisions-made-workspace-56.md`). Test `tests/workspace_table_window_js_test.php`.
- A note or a Word file: Insert's "Document" (`channel-note-send-as-word.md`); a table or an Excel file: Insert's "Table" (`channel-table-window.md`).

## What is it under 576 px?
- One row (R1 lines 10-12, owner 2026-12-04, `workflow/decisions-made-workspace-54.md`): a round "+" (`.ws-composer-plus`, 40 px), the pill field with its hint (corner `calc(var(--pg-icon-button-touch) / 2)`), then the microphone, or Send (with its clock) once there is text. A grid; the tools row is `display: contents` and shows only Send, the microphone and the count.
- "+" opens `toolsSheet()`: a `drawer drawer-bottom` (`.ws-tools-sheet`, top corners `--pg-radius-bottom-sheet`) of worded lines: Attach a file, Mention someone, Tag a record, Insert an emoji, Insert, New canvas, Slash commands, Format (Aa), Rewrite with AI when shown. A line runs its tool after the sheet has closed; a tool's menu stands by "+" (`shownTool()`).
- With Aa on (`.ws-composer.is-expanded`) the box is the 576-768 px layout: field on top, every tool and the marks under it, the icon buttons 30 px so the row fits 375 px.
- The placeholder (`.ws-rich.is-empty::before`) is capped to `calc(100% - 1.8rem)`, the pill's two .9rem paddings: with the shared `- .5rem` a long channel name overflowed and drew a horizontal scrollbar under an empty box (#15040).
- Test: `tests/workspace_composer_round_test.php`.

## What is it from 576 to 768 px?
- The wide layout (#10495): the field full width on top (16px, at least 2.5rem), the tools with Send under it. `.ws-composer-tools` wraps, pads narrow to .4rem and the gap to .1rem, so Send is never cut in the narrow discussion panel (#3941, #13263). Worded buttons are 44 px high (#10550); icon buttons keep their round size. Test: `tests/workspace_composer_phone_test.php`.
- Aa on (#13263): the inserts, Aa and Send, then the marks on a line of their own (`.ws-composer-tools.is-expanded::after`); the field starts at 4.5rem.

## How does it ride on the keyboard?
- On a phone `bindFit()` sizes the fixed `.ws-app` by the visual viewport (`--ws-fit-top`, `--ws-fit-h`), also on `.ws-app:not(:has(.ws-home))` (#11320). While the keyboard is up (`body.ws-keyboard`) the catch-up strip and the tabs hide; the expanded box is capped to 2.5-6rem and its hint hides (#10549).
- A touch screen shows no "Ctrl+Enter to send": it sends with the button (`enterSends()`, #13263).

## Why?
- Owner (2026-10-31, `workflow/decisions-made-workspace-5.md`): on a phone the box rides on the keyboard, the messages keep the screen.

Related: docs/memory/workspace/workspace-composer-touch.md, docs/memory/workspace/workspace-composer-menu-follow.md, docs/memory/ui/look-rounder-tokens.md
