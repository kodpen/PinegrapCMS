---
name: look-rounder-tokens
description: The rounder look (RL1): corner and size tokens, the .pg-round scope (pill buttons, tabs, row fields; round 30/40 px icon buttons), the Design examples part "Rounder parts (Workspace)"
module: look_examples
---

## What did RL1 add?
- Board R0 of `workspace/workspace-rounder-look-drawing.md` (plan `plans/workspace-rounder-look.md`, owner 2026-12-04, `workflow/decisions-made-workspace-54.md`): the measures as tokens of the look and the part "Rounder parts (Workspace)" on the Design examples screen, light, dark and the phone pane.
- Only the look: no screen changed in RL1. A screen takes the rounder look when its step puts `.pg-round` on its container.

## Which tokens are there?
- On `:root` alone in `backend.src.css` (they do not flip with the theme, so a `[data-bs-theme]` subtree inside `.pg-round` keeps the rounder values): `--pg-radius-round` 999px, `--pg-radius-bubble` 16, `--pg-radius-chip` 14, `--pg-radius-task-card` 16, `--pg-radius-column` 20, `--pg-radius-menu` 16, `--pg-radius-dialog` 20, `--pg-radius-bottom-sheet` 26 (top corners only), `--pg-icon-button-round` 30, `--pg-icon-button-touch` 40. A card stays `--pg-radius-card` 16.
- The recipes' control corners and sizes became tokens with look A's old numbers: `--pg-radius-button` 10, `-button-sm` 8, `-icon-button` 9, `-icon-button-sm` 8, `-seg` 11, `-seg-item` 8, `-field` 10, `-field-sm` 9; `--pg-icon-button-size` 32, `-size-sm` 28. Outside `.pg-round` nothing moved.
- A rule never writes a corner as a number: it reads one of these.

## What does `.pg-round` do?
- It sets the control corner tokens to `--pg-radius-round`: `.pg-button` (and `-sm`), `.pg-seg` and `.pg-seg-item` (tabs are the same track, the chosen one the raised thumb, no underline), `.pg-input-sm` (a search field or select in a row), a search field of full size; a textarea keeps `--pg-radius-field`.
- `.pg-icon-button` becomes a circle, 30 px; under 576 px both sizes are 40 px. Pressed (`aria-pressed`, `.is-active`) or open (`aria-expanded="true"`) it keeps the quiet gray fill. Its name goes in `title` and `aria-label`.
- Under 576 px a tablist (`.pg-seg[role="tablist"]`) inside `.pg-round` spans the width and its tabs share it with 4 px padding, so five words stand whole at 375 px and the track never scrolls.
- A tab's count is `.pg-seg-badge` (a small round badge after the word); it works outside the scope too.

## Where is it shown, and what pins it?
- `pg_look_examples_round_section()` in `includes/fn/look_examples.php`, the last part, marked `'phone' => true`: the phone pane draws marked parts before the patterns. Its corner swatches (`.pg-look-corner*`) name each token.
- `test_look_examples_rounder_parts()` in `tests/look_examples_test.php`: each measure's value, the scope's tokens, the 40 px phone rule, every recipe reading its corner token.

## Which shared parts did RL8 add?
- `.pg-icon-button-fill`: a filled icon button (`.pg-button-fill`'s fill, kept on hover), shown in "Rounder parts"; `.pg-round .menu` takes `--pg-radius-menu`.
- `ws_bar_new_html()` (the round filled "new" of a list bar under 576 px, `sm:d-none`, beside the worded `d-none sm:d-inline-flex` button) and `ws_more_menu_html()` (a "⋯" and its menu, icon and word per item, danger last under a divider) in `includes/workspace/screen.php`; `.ws-bar-list` orders a `.ws-bar` as board L1 under 576 px. RL9 and RL10 reuse them (`workspace/workflow-tables-data-list.md`).

## What do the later steps do?
- `--pg-radius-bubble` stays a token of the Design examples screen; a channel's message has no bubble since #13399 (`workflow/decisions-made-workspace-57.md`).
- RL2 to RL11 put `.pg-round` on their part's container and use the corner tokens for bubbles, chips, task cards, columns, menus, dialogs and the bottom sheet; a row under 576 px holds what fits at 375 px, the rest in a "⋯" menu or a second line (R0 line 7).

Related: docs/memory/ui/look-type-and-recipes.md, docs/memory/ui/look-design-examples.md, docs/memory/ui/panel-radius-tokens.md, docs/memory/plans/workspace-rounder-look.md
