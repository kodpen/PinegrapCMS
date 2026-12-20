---
name: dashboard-v2-card-settings
description: New dashboard's Card settings open on the card (DG3): a 312 px popover under the three dots, a sheet on a phone; each choice saves at once; Width reflows the grid
---

## What does Card settings open?
- Outside edit mode, the menu's Card settings (`pgDash.edit.settings(id)` in `assets/js/pg_dash_edit.js`) opens `popOpen(id)`: a dialog on the card, 312 px (`.pg-dash-pop`, 19.5rem) under the three dots, as board 5 of `ui/dashboard-gallery-drawing/gallery.html` (removed once built; in git at `592ad1f18a`) draws it. In edit mode the same item opens the settings under the card's tool row.
- Head: the card's title and a Close cross; groups Width, Period, Compare, Card parts and the "New" badge, each only where the card has it; foot: "Saved" after a save, Done.
- A phone-narrow dashboard (its content under 38rem, or a window under 640 px) gets a sheet from the foot of the screen over a `--pg-scrim` backdrop (`.pg-dash-pop-sheet`), placed after the grid, not in the card: a card style with a backdrop blur (Glass) holds a fixed child inside itself.

## Which function draws the groups?
- `settingsGroups(item, holder, withWidth, changed)`: edit mode's settings button draws them under the tool row without Width (the tool row has it); the popover with Width and a `changed` that saves.

## What does a choice do?
- It changes the entry, then `save(true, null, null, onDone, id)` sends it through `dashboard_layout_save` at once, as the period pill does; only that card changes in the stored layout (`dashboard-v2-edit-mode.md`); the foot then shows "Saved". A failed save shows the toast "The change could not be saved."
- Period, Compare and a part ask the card again (`pgDash.reload()`); Width sets `data-width` and the grid reflows without edit mode; the badge sets `data-badge`.

## How do focus and closing work?
- Focus goes to the first control and stays inside (Tab wraps). Escape, Done and Close return it to the three dots (looked up again: a renderer may have drawn the menu anew). A press outside closes it without moving focus; entering edit mode closes it. While open the card is lifted (`.pg-dash-popping`, z-index 30) above its neighbours.

## What checks it?
- `tests/dashboard_v2_card_menu_test.php` (`test_dashboard_v2_card_settings_on_card`).

Related: `dashboard-v2-card-menu.md`, `dashboard-v2-edit-mode.md`, `dashboard-v2-phone-look.md`.
