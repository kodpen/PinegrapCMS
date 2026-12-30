---
name: settings-keeper-row
description: The row Site keeper of Site Settings › Assistants and agents: its forms not set up, running, paused and not offered, what the first request reads of it, its Pause and Go on
---

## Which forms has the row?
- `ws_site_keeper_part()` (`includes/workspace/site_keeper_card.php`), an administrator's, card `#pgset-ws-keeper`.
- Not set up (no keeper, an ended one, or one nothing was allowed to yet): the sentence with "How does this work?" (guide key `ws-keeper`), the ready duties as chips, "Set up the Site keeper". No pill.
- Running: each duty with its rhythm, last run and pill, the day's use as a bar, "Open the Site keeper", "Pause". Pill On; amber, with the reason as the shut row's line, when it is on and starts nothing. Such a row opens first (`attention`).
- Paused: the same with the pill Paused, the keeper screen's sentence of a pause and "Go on". It never reads "Set up the Site keeper".
- Not offered: the sentence and the contact link alone; no pill, no lock, no word of a refusal, also under a private label and where a keeper still lives. That one is paused or removed on its own screen.

## What is not in the row?
- Its duties' acts, permission, share, reports and notebook: they stay on the keeper's screen (`site_keeper.php`). The pane holds no field of the keeper.

## What does the first request read?
- The keeper, what is allowed and, while it is on, its allowance and the reason nothing starts, in the order of the screen's band. No run, week or paused duty is read.
- The body is the later part `keeper` (`ui/settings-pane-later-parts.md`), `ws_site_keeper_row_part()`. `settings_pane.php` draws it without the pane's own files, so a file whose function the body calls is required in `ws_site_keeper_row_html()`.
- A row that arrives open is read by `pg_settings_later_script()` when the page is whole, and again each time the dialog draws a pane; before, it stayed at "Loading…".

## Why can the row and the keeper's screen not differ?
- Both draw the bar with `ws_keeper_use_html()` and take a duty's pill and rhythm from `ws_keeper_duty_pill()` and `ws_keeper_duty_rhythm()` (`site_keeper_running.php`). An allowance that could not be read draws no bar.
- Pause and Go on are the named submits `ws_keeper_pause` and `ws_keeper_go_on` of the pane's form, so the pane is saved with them; `ws_site_keeper_row_post()` makes the move of the keeper's own switch (`ws_site_keeper_move()`), with no question first, as there.

## Tests
- `tests/settings_keeper_row_test.php`.

Related: docs/memory/workspace/site-keeper-row.md, docs/memory/ui/settings-assistants-help-lines.md
